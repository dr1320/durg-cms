#!/usr/bin/env bash
# DURG-CMS operations helper (installed as /usr/local/bin/durgctl)
set -euo pipefail
DEST="${DURG_DIR:-/opt/durg-cms}"
export DURG_CALLER_PWD="$PWD"   # relative file arguments (enroll-import)
cd "$DEST" 2>/dev/null || { echo "No DURG-CMS install in $DEST"; exit 1; }
[ "$(id -u)" -eq 0 ] || { echo "run with sudo"; exit 1; }
dc() {
  local f=(-f "$DEST/compose.yml"); [ -f "$DEST/compose.fleetca.yml" ] && f+=(-f "$DEST/compose.fleetca.yml")
  [ -f "$DEST/compose.syslog.yml" ] && f+=(-f "$DEST/compose.syslog.yml")
  [ -f "$DEST/compose.ipv6.yml" ] && f+=(-f "$DEST/compose.ipv6.yml")   # 2.8.1: local install on ::1 too
  docker compose "${f[@]}" --project-directory "$DEST" "$@"
}
set_kv() { if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi; chown 82:0 .env; chmod 660 .env; }
prof() { true; }
# the application reads the enrollment keypair (mounted read-only); only its service user (uid 82) may
enroll_perms() { [ -f sites/enroll/cms-enroll.key ] || return 0
  chgrp 82 sites/enroll sites/enroll/cms-enroll.key sites/enroll/cms-enroll.crt; chmod 750 sites/enroll; chmod 640 sites/enroll/cms-enroll.key; }   # the HTTPS proxy is part of every install since 2.6.5
TAG="$(grep '^DURG_TAG=' .env | cut -d= -f2)"
# security commands (unlock, allow, enforce, egress, integrity, syslog, security-audit ...)
# shellcheck disable=SC1091
[ -f "$DEST/scripts/durg-secctl.sh" ] && . "$DEST/scripts/durg-secctl.sh"

case "${1:-help}" in
  status)  dc $(prof) ps ;;
  logs)    shift; dc $(prof) logs -f --tail=200 "$@" ;;
  start)   mkdir -p nginx; [ -f nginx/allow.conf ] || _s_write_allow; touch nginx/exempt.conf
           durg_net_migrate durg-cms; dc $(prof) up -d; durg_sec egress reapply || true ;;
  stop)    dc $(prof) stop ;;
  restart) dc $(prof) restart ;;
  artisan) shift; dc exec app php artisan "$@" ;;
  backup)
    OUTDIR="${2:-/var/backups/durg-cms}"; mkdir -p "$OUTDIR"; chmod 700 "$OUTDIR"
    STAMP="$(date +%Y%m%d-%H%M%S)"; TMP="$(mktemp -d)"
    cp .env "$TMP/durg.env"
    dc exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --single-transaction --routines "$MYSQL_DATABASE"' | gzip > "$TMP/db.sql.gz"
    # 3.2: without the update packs (several GB; bring them in again from their media with durgctl *pack-import)
    docker run --rm --entrypoint tar -v durg-cms_storage:/s:ro -v "$TMP":/b "durg-cms-web:${TAG}" -czf /b/storage.tgz \
      --exclude=./app/updates/signatures --exclude=./app/updates/firmware -C /s .
    EXTRA=""; if [ -d sites/enroll ]; then tar -czf "$TMP/enroll.tgz" -C sites enroll && EXTRA=enroll.tgz; fi
    if [ -d tls ]; then tar -czf "$TMP/tls.tgz" tls && EXTRA="$EXTRA tls.tgz"; fi
    tar -cf "$OUTDIR/durg-cms-backup-$STAMP.tar" -C "$TMP" durg.env db.sql.gz storage.tgz $EXTRA
    chmod 600 "$OUTDIR/durg-cms-backup-$STAMP.tar"; rm -rf "$TMP"
    echo "Backup: $OUTDIR/durg-cms-backup-$STAMP.tar"
    echo "It contains APP_KEY, firewall credentials, the web certificate key${EXTRA:+ and the enrollment private key} — store it encrypted/offline." ;;
  enroll-keygen)
    shift; DURG_OPENSSL_IMAGE="durg-cms:${TAG}" sh "$DEST/sites/enroll-keygen.sh" "$DEST/sites" "$@"
    enroll_perms ;;
  enroll-import)   # 2.7.0: the same import as Firewalls > Import enrollment file (into DURG-CMS, no key files)
    shift; files=(); opts=()
    while [ $# -gt 0 ]; do
      case "$1" in
        --group|--company) opts+=("--group=${2:?$1 needs a value}"); shift ;;
        --name|--address) opts+=("$1=${2:?$1 needs a value}"); shift ;;
        --*) opts+=("$1") ;;
        *) f="$1"; [[ "$f" == /* ]] || f="${DURG_CALLER_PWD:-.}/$f"; files+=("$f") ;;
      esac; shift
    done
    [ ${#files[@]} -gt 0 ] || { echo "usage: durgctl enroll-import FILE.p7m... [--group NAME] [--name N] [--address A] [--dry-run] [--force] [--moved]"; exit 1; }
    rc=0
    for f in "${files[@]}"; do
      echo "== $f"; [ -r "$f" ] || { echo "  cannot read $f"; rc=1; continue; }
      dc exec -T app php artisan durg:enroll-import - "${opts[@]}" < "$f" || rc=1
    done
    exit $rc ;;
  sigpack-import|fwpack-import)  # 3.2: a signature pack (durg-sigpack.sh) or an offline firmware update pack
                                 # (durg-updatepack.sh) for Updates; streamed in on stdin, nothing mounted
    kind=signatures; [ "$1" = fwpack-import ] && kind=firmware
    shift; f="${1:-}"; [ -n "$f" ] || { echo "usage: durgctl sigpack-import|fwpack-import PACK [--sha256 HEX] [--name NAME]"; exit 1; }
    shift; [[ "$f" == /* ]] || f="${DURG_CALLER_PWD:-.}/$f"
    [ -r "$f" ] || { echo "cannot read $f"; exit 1; }
    [ $# -gt 0 ] || { [ -r "$f.sha256" ] && set -- --sha256 "$(awk '{print $1; exit}' "$f.sha256")"; }
    echo "importing $(basename "$f") ($(du -h "$f" | cut -f1)) ..."
    dc exec -T app php artisan durg:pack-import "$kind" - --name="$(basename "$f")" "$@" < "$f" ;;
  intel-key)       # 3.3: the public key that vulnerability packs (scripts/durg-intelpack.sh) have to be signed with
    shift; f="${1:-}"; [ -n "$f" ] || { echo "usage: durgctl intel-key FILE.pub"; exit 1; }
    [[ "$f" == /* ]] || f="${DURG_CALLER_PWD:-.}/$f"
    [ -r "$f" ] || { echo "cannot read $f"; exit 1; }
    dc exec -T app php artisan durg:intel key - < "$f" ;;
  intel-import)    # 3.3: a signed vulnerability pack (FreeBSD vuln.xml, CISA KEV, EPSS)
    shift; f="${1:-}"; [ -n "$f" ] || { echo "usage: durgctl intel-import PACK.tgz"; exit 1; }
    [[ "$f" == /* ]] || f="${DURG_CALLER_PWD:-.}/$f"
    [ -r "$f" ] || { echo "cannot read $f"; exit 1; }
    dc exec -T app php artisan durg:intel import - < "$f" ;;
  wg-keys)         # 2.7.0: site_id,wg_pubkey for durg-cms-peers.sh on the WireGuard hub
    dc exec -T app php artisan durg:wg-keys ;;
  baseline)        # 2.7.0: expected DURG-FW release of the fleet (status board, durgctl sites)
    shift; dc exec -T app php artisan durg:baseline "$@" ;;
  sites)           # 2.7.0: checks the firewalls DURG-CMS manages (exported from its database into a throw-away container)
    shift; mkdir -p "$DEST/sites/reports" "$DEST/sites/certs"
    # runs as the application user (the containers have no capabilities: root could not write the app cache)
    chgrp 82 "$DEST/sites/reports" "$DEST/sites/certs"; chmod 2770 "$DEST/sites/reports" "$DEST/sites/certs"
    dc run --rm --no-deps --user 82:82 -e LOG_CHANNEL=stderr --entrypoint sh -v "$DEST/sites:/sites" app -c '
      set -e; php artisan durg:sites-export /tmp/s >/dev/null
      cp /sites/durg-cms-privileges.csv /sites/privilege-probes.txt /tmp/s/
      [ -f /sites/fleet-ca.pem ] && cp /sites/fleet-ca.pem /tmp/s/ || true
      ln -s /sites/reports /tmp/s/reports; ln -s /sites/certs /tmp/s/certs
      SITES_DIR=/tmp/s sh /sites/site-check.sh "$@" | sed "s#/tmp/s/#sites/#g"' durg-sites "$@" ;;
  fleet-ca)
    case "${2:-}" in
      "") if [ -f compose.fleetca.yml ]; then openssl x509 -in sites/fleet-ca.pem -noout -subject -enddate
          else echo "No fleet CA: firewalls are trusted by per-site key pins."; fi; exit 0 ;;
      --remove) rm -f compose.fleetca.yml sites/fleet-ca.pem; set_kv FIREWALL_CA_BUNDLE "" ;;
      *) [ -f "$2" ] || { echo "usage: durgctl fleet-ca <ca.pem> | --remove"; exit 1; }
         grep -q "PRIVATE KEY" "$2" && { echo "$2 contains a private key: give the CA certificate only"; exit 1; }
         openssl x509 -in "$2" -noout -text 2>/dev/null | grep -q "CA:TRUE" || { echo "$2 is not a CA certificate"; exit 1; }
         openssl x509 -in "$2" -noout -text | grep -q "Subject Alternative Name" && { echo "$2 looks like a firewall's own certificate; give the issuing CA"; exit 1; }
         install -m 0644 "$2" sites/fleet-ca.pem
         printf '%s\n' "services:" \
           '  app:       { volumes: [ "./sites/fleet-ca.pem:/etc/durg/fleet-ca.pem:ro" ] }' \
           '  worker:    { volumes: [ "./sites/fleet-ca.pem:/etc/durg/fleet-ca.pem:ro" ] }' \
           '  scheduler: { volumes: [ "./sites/fleet-ca.pem:/etc/durg/fleet-ca.pem:ro" ] }' > compose.fleetca.yml
         set_kv FIREWALL_CA_BUNDLE /etc/durg/fleet-ca.pem ;;
    esac
    dc $(prof) up -d --force-recreate app worker scheduler; "$0" fleet-ca ;;
  url)
    if [ -z "${2:-}" ]; then grep '^APP_URL=' .env; exit 0; fi
    case "$2" in http://*|https://*) ;; *) echo "usage: durgctl url https://<host>"; exit 1 ;; esac
    set_kv APP_URL "${2%/}"; dc $(prof) up -d --force-recreate app worker scheduler reverb web
    h="${2%/}"; h="${h#*://}"; h="${h%%[:/]*}"; set_kv DURG_PUBLIC_HOST "$h"; dc up -d --force-recreate caddy >/dev/null 2>&1
    echo "APP_URL=${2%/}. Make the certificate name it: durgctl cert --renew (self-signed) or durgctl cert --import" ;;
  workers)
    n="${2:?usage: durgctl workers <number>}"
    case "$n" in ''|*[!0-9]*) echo "number required"; exit 1 ;; esac
    if grep -q '^DURG_WORKERS=' .env; then sed -i "s/^DURG_WORKERS=.*/DURG_WORKERS=$n/" .env; else echo "DURG_WORKERS=$n" >> .env; fi
    chown 82:0 .env; chmod 660 .env
    dc $(prof) up -d --scale worker="$n" worker
    echo "Workers: $n" ;;
  queue)
    dc exec app php artisan queue:monitor redis:default --max=100 ;;
  cert|ca)
    T="$DEST/scripts/tls-cert.sh"; export DURG_OPENSSL_IMAGE="durg-cms:${TAG}"
    case "${2:-}" in
      "") bash "$T" show "$DEST/tls"; cp "$DEST/tls/cert.pem" "$DEST/durg-cms-cert.pem"
          echo "Certificate (no key) saved as $DEST/durg-cms-cert.pem: import it in a browser to trust this address." ;;
      --renew)
          shift 2; h="$(grep '^DURG_PUBLIC_HOST=' .env | cut -d= -f2-)"; h="${h:-localhost}"
          # the names of the last self-signed certificate (kept also while an imported one is used)
          old="$(cat "$DEST/tls/names" 2>/dev/null || bash "$T" show "$DEST/tls" 2>/dev/null | sed -n 's/^    \(DNS\|IP\)/\1/p' | tr -d ' ' | tr ',' '\n' | sed 's/^DNS://; s/^IPAddress://' || true)"
          # shellcheck disable=SC2086
          bash "$T" new "$DEST/tls" "$h" localhost 127.0.0.1 $old "$@"
          dc up -d --force-recreate caddy >/dev/null 2>&1 || { echo "HTTPS proxy did not restart: durgctl logs caddy"; exit 1; }; echo "HTTPS proxy restarted with this certificate." ;;
      --import)
          bash "$T" import "$DEST/tls" "${3:?usage: durgctl cert --import cert.pem key.pem}" "${4:?key.pem}"
          dc up -d --force-recreate caddy >/dev/null 2>&1 || { echo "HTTPS proxy did not restart: durgctl logs caddy"; exit 1; }; echo "HTTPS proxy restarted with this certificate." ;;
      *) echo "usage: durgctl cert [--renew [extra names/IPs...] | --import cert.pem key.pem]"; exit 1 ;;
    esac ;;
  security-audit|audit|unlock|captcha|allow|enforce|ratelimit|egress|integrity|syslog|setup-token)
    c="$1"; shift; durg_sec "$c" "$@" ;;
  uninstall)
    read -r -p "Remove containers AND all data (database, uploads)? Type YES: " a
    [ "$a" = YES ] || exit 1
    dc down -v; rm -f /usr/local/bin/durgctl
    echo "Removed. Config left in $DEST (delete manually). Docker itself was not removed." ;;
  *) cat <<USAGE
durgctl status | logs [service] | start | stop | restart
        artisan <command>          run a Laravel artisan command
        sites [--privileges]       check every DURG-FW DURG-CMS manages (TLS, pin, key, version, privileges)
        fleet-ca [<ca.pem>|--remove]  trust DURG-FW certificates issued by one internal CA
        enroll-keygen [--show|--test|--force]  keypair DURG-FW enrollment files are encrypted to
        enroll-import FILE.p7m... [--group NAME] [--dry-run]  add or renew DURG-FW units (same as the web page)
        baseline [4.0.119|none]     expected DURG-FW release of the fleet
        wg-keys                    site_id,wg_pubkey of enrolled units (hub: durg-cms-peers.sh --keys)
        url [https://host]         show or change the address of DURG-CMS
        cert                       show the web certificate (self-signed, made here) and its fingerprint
        cert --renew [names...]    new self-signed certificate (same names, plus any given)
        cert --import cert key     use a certificate issued by your organisation (HSTS on)
        workers <n>                set the number of queue workers
        queue                      jobs waiting in the default queue
        backup [dir]               DB + uploads + .env + enrollment key into one tar (default /var/backups/durg-cms)
        security-audit             check containers, TLS, headers, host and accounts (SECURITY-DURG.md)
        audit [n]                  last n lines of the audit trail (sign-ins and changes)
        unlock [addr|--all|--list] release addresses locked out after failed sign-ins
        captcha on|off|status      sign-in CAPTCHA (off needs --for 2h --reason "...")
        allow add|del|list <net>   allowed client networks; enforce on|off applies them
        ratelimit exempt add|del|list <net>   sources never rate-limited (e.g. a scanner)
        egress on|off|status       containers reach only DURG_INTERNAL_NETS (air gap)
        integrity                  code in every container unchanged since the image build
        syslog <host:port> <ca.pem> | --off   send all logs (with the audit trail) over TLS
        setup-token                token asked when the first administrator is created
        uninstall                  remove containers and data
USAGE
  ;;
esac
