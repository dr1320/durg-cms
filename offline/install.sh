#!/usr/bin/env bash
# DURG-CMS air-gapped installer. Run from the extracted bundle directory:
#   sudo ./install.sh --https 192.168.10.5    # HTTPS for this address  -> https://192.168.10.5
#   sudo ./install.sh                         # this computer only      -> https://localhost
#   sudo ./install.sh --upgrade               # load a newer bundle, keep data (a plain-HTTP install becomes HTTPS)
#   sudo ./install.sh --restore backup.tar    # new machine from a durgctl backup
# DURG-CMS is served over HTTPS only, with a self-signed certificate made on this host (as the DURG-FW
# web GUI); replace it later with one issued by your organisation: durgctl cert --import cert.pem key.pem
# Options: --san NAME|IP   extra name or address in the certificate (repeatable)
#          --dir /opt/durg-cms (install location)
#          --bundle-key SHA256   fingerprint of the bundle signing key (from the
#                    build site, by a second route); required the first time a
#                    signed bundle is installed, pinned afterwards
set -euo pipefail
BUNDLE="$(cd "$(dirname "$0")" && pwd)"
DEST=/opt/durg-cms
MODE=local HOST=localhost ACTION=install RESTORE="" BUNDLE_FP="" SANS=()

while [ $# -gt 0 ]; do
  case "$1" in
    --lan)     echo "Plain HTTP was removed in 2.6.5: use --https ${2:-<IP or host name>}"; exit 1 ;;
    --https)   MODE=https; HOST="${2:?IP or hostname required}"; shift ;;
    --san)     SANS+=("${2:?name or IP required}"); shift ;;
    --upgrade) ACTION=upgrade ;;
    --restore) ACTION=restore; RESTORE="$(realpath "${2:?backup file required}")"; shift ;;
    --dir)     DEST="${2:?}"; shift ;;
    --bundle-key) BUNDLE_FP="$(echo "${2:?}" | tr -d ': ' | tr 'A-F' 'a-f')"; shift ;;
    -h|--help) sed -n '2,13p' "$0"; exit 0 ;;
    *) echo "Unknown option: $1"; exit 1 ;;
  esac; shift
done

say() { printf '\n\033[1m[durg] %s\033[0m\n' "$*"; }
die() { printf '\n[durg] ERROR: %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" -eq 0 ] || die "run with sudo"
# shellcheck disable=SC1091
. "$BUNDLE/release.env"

# ---------------------------------------------------------------- 1. integrity
say "Verifying bundle integrity"
(cd "$BUNDLE" && sha256sum --quiet -c SHA256SUMS) || die "checksum mismatch — bundle is corrupt or altered"
# Signature (DURG-FW IMAGE_SIGN / PKG_PIN_STRICT): a pinned key must sign every later bundle
PIN=/etc/durg-cms/bundle.pub
if [ -f "$BUNDLE/SHA256SUMS.sig" ] && [ -f "$BUNDLE/durg-bundle.pub" ]; then
  command -v openssl >/dev/null || die "openssl is required to verify the bundle signature"
  FP="$(openssl pkey -pubin -in "$BUNDLE/durg-bundle.pub" -outform DER | sha256sum | cut -d' ' -f1)"
  if [ -f "$PIN" ]; then
    cmp -s "$PIN" "$BUNDLE/durg-bundle.pub" || die "bundle signed with a DIFFERENT key than the one pinned in $PIN (fingerprint $FP)"
  elif [ -z "$BUNDLE_FP" ]; then
    die "signed bundle: confirm its key with --bundle-key <fingerprint> (this bundle: $FP; compare with the build site)"
  elif [ "$BUNDLE_FP" != "$FP" ]; then
    die "bundle key fingerprint $FP does not match --bundle-key"
  fi
  openssl dgst -sha256 -verify "$BUNDLE/durg-bundle.pub" -signature "$BUNDLE/SHA256SUMS.sig" "$BUNDLE/SHA256SUMS" >/dev/null \
    || die "bundle signature INVALID"
  install -D -m 0644 "$BUNDLE/durg-bundle.pub" "$PIN"
  say "Bundle signature valid (key $FP, pinned in $PIN)"
elif [ -f "$PIN" ]; then
  die "this installation only accepts signed bundles (key pinned in $PIN); this bundle is not signed"
else
  echo "  note: unsigned bundle (checksums verified only)"
fi

HOST_ARCH="$(uname -m)"
case "$HOST_ARCH" in x86_64) HA=amd64 ;; aarch64) HA=arm64 ;; *) HA="$HOST_ARCH" ;; esac
[ "$HA" = "$DURG_ARCH" ] || die "bundle is for $DURG_ARCH, this machine is $HA"

# ------------------------------------------------------------- 2. docker engine
if docker compose version >/dev/null 2>&1; then
  say "Docker already installed: $(docker --version)"
else
  say "Installing Docker Engine from bundle (static binaries)"
  command -v iptables >/dev/null || die "iptables is required by Docker (install it from your distro media)"
  tar -xzf "$BUNDLE/docker-engine/docker.tgz" -C /tmp
  install -m 0755 /tmp/docker/* /usr/local/bin/ && rm -rf /tmp/docker
  install -D -m 0755 "$BUNDLE/docker-engine/docker-compose" /usr/local/lib/docker/cli-plugins/docker-compose
  getent group docker >/dev/null || groupadd --system docker
  cat > /etc/systemd/system/docker.service <<'UNIT'
[Unit]
Description=Docker Engine (static, DURG-CMS bundle)
After=network-online.target
Wants=network-online.target

[Service]
Type=notify
ExecStart=/usr/local/bin/dockerd
ExecReload=/bin/kill -s HUP $MAINPID
Restart=always
RestartSec=2
LimitNOFILE=infinity
LimitNPROC=infinity
TasksMax=infinity
Delegate=yes
KillMode=process
OOMScoreAdjust=-500

[Install]
WantedBy=multi-user.target
UNIT
  systemctl daemon-reload
  systemctl enable --now docker
  for i in $(seq 1 30); do docker info >/dev/null 2>&1 && break; sleep 1; done
  docker info >/dev/null 2>&1 || die "Docker failed to start — see: journalctl -u docker"
fi

# ------------------------------------------------------------------- 3. images
say "Loading images (this can take a few minutes)"
gunzip -c "$BUNDLE/images/durg-cms-images.tar.gz" | docker load

# ------------------------------------------------------------------- 4. files
mkdir -p "$DEST"
install -m 0644 "$BUNDLE/compose.yml" "$BUNDLE/Caddyfile" "$BUNDLE/NOTICE" "$DEST/"
[ -f "$BUNDLE/LICENSE" ] && install -m 0644 "$BUNDLE/LICENSE" "$DEST/"
install -m 0755 "$BUNDLE/durgctl.sh" /usr/local/bin/durgctl
install -D -m 0755 "$BUNDLE/tls-cert.sh" "$DEST/scripts/tls-cert.sh"
install -d -m 0755 "$DEST/scripts" "$DEST/nginx"
install -m 0644 "$BUNDLE/durg-secctl.sh" "$DEST/scripts/durg-secctl.sh"
install -m 0755 "$BUNDLE/security-env.sh" "$DEST/scripts/security-env.sh"
[ -f "$BUNDLE/SECURITY-DURG.md" ] && install -m 0644 "$BUNDLE/SECURITY-DURG.md" "$DEST/"
touch "$DEST/nginx/exempt.conf"
install -m 0644 "$BUNDLE/release.env" "$DEST/release.env"
# Multi-site tooling (never overwrites your sites.csv or keys)
install -d -m 0755 "$DEST/sites" "$DEST/sites/certs" "$DEST/sites/reports"
install -m 0755 "$BUNDLE/sites/site-check.sh" "$DEST/sites/site-check.sh"
install -m 0755 "$BUNDLE/sites/enroll-keygen.sh" "$DEST/sites/enroll-keygen.sh"
rm -f "$DEST/sites/enroll-import.sh"   # 2.7.0: durgctl enroll-import imports into DURG-CMS itself
for f in sites.csv.example privilege-probes.txt durg-cms-privileges.csv durg-cms-privileges.md README.md; do
  install -m 0644 "$BUNDLE/sites/$f" "$DEST/sites/$f"
done
# 2.7.0: API keys live only in DURG-CMS; key files from older versions are no longer used
if ls "$DEST"/sites/keys/*.txt 2>/dev/null | grep -qv "/README.txt$"; then
  echo "  note: $DEST/sites/keys/ holds API key files from an older version; import those sites"
  echo "        (Firewalls > Import enrollment file, or they are already added) and delete the files"
fi
# Brand assets (logo files to upload under Settings > Customization)
cp -r "$BUNDLE/branding" "$DEST/"
cd "$DEST"
# the enrollment keypair is mounted read-only into the application, readable by its service user only
install -d -m 0750 "$DEST/sites/enroll"; chgrp 82 "$DEST/sites/enroll"
if [ -f sites/enroll/cms-enroll.key ]; then chgrp 82 sites/enroll/cms-enroll.key sites/enroll/cms-enroll.crt; chmod 640 sites/enroll/cms-enroll.key; fi
dc() {
  local f=(-f "$DEST/compose.yml")
  for o in fleetca syslog ipv6; do [ -f "$DEST/compose.$o.yml" ] && f+=(-f "$DEST/compose.$o.yml"); done
  docker compose "${f[@]}" --project-directory "$DEST" "$@"
}
# 2.8.1: a "this computer only" install (HTTPS_BIND=127.0.0.1) also answers on the IPv6 loopback, because
# "localhost" resolves to ::1 first. Only when the host has ::1 (a host with IPv6 switched off still starts).
loopback6() {
  if [ "$(grep '^HTTPS_BIND=' .env | cut -d= -f2-)" = 127.0.0.1 ] && ip -6 addr show dev lo 2>/dev/null | grep -q 'inet6 ::1/'; then
    printf '%s\n' '# this computer only: also on the IPv6 loopback (written by install.sh)' 'services:' '  caddy:' \
      '    ports:' '      - "[::1]:443:443"' '      - "[::1]:80:80"     # redirect to HTTPS only' > compose.ipv6.yml
  else
    rm -f compose.ipv6.yml
  fi
}

set_kv() {  # set_kv KEY VALUE  (adds the key if missing)
  if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi
}
# 3.1: the host's time zone for the application (audit times, home page, reports); UTC if unknown
host_tz() {
  local tz=""
  command -v timedatectl >/dev/null 2>&1 && tz="$(timedatectl show -p Timezone --value 2>/dev/null)"
  [ -n "$tz" ] || tz="$(readlink /etc/localtime 2>/dev/null | sed -n 's#.*/zoneinfo/##p')"
  [ -n "$tz" ] || tz="$(cat /etc/timezone 2>/dev/null)"
  printf '%s' "$tz" | grep -Eq '^[A-Za-z][A-Za-z0-9_+/-]{0,63}$' && printf '%s' "$tz" || printf 'UTC'
}
# 3.2: this host's own unicast addresses (not Docker's bridges): a unit sees DURG-CMS connect from one of them,
# so "Block IP" must never put them on a unit's block list (it would cut the management connection)
host_addrs() {
  ip -o addr show scope global 2>/dev/null | awk '$2 != "docker0" && $2 !~ /^br-/ && $2 !~ /^veth/ {split($4, a, "/"); print a[1]}' \
    | grep -E '^[0-9a-fA-F:.]+$' | sort -u | tr '\n' ' ' | sed 's/ $//'
}
never_block_default() {  # once: an admin's own DURG_NEVER_BLOCK is never changed
  grep -q '^DURG_NEVER_BLOCK=' .env && return 0
  local a; a="$(host_addrs)"
  set_kv DURG_NEVER_BLOCK "\"$a\""
  [ -n "$a" ] && echo "  Block IP never blocks this host's addresses: $a (DURG_NEVER_BLOCK in .env; add NAT addresses there)"
}
profile_args() { true; }   # the HTTPS proxy is part of every install since 2.6.5
# The web certificate (as the DURG-FW web GUI: self-signed, made here). Names: the host, plus localhost
# and 127.0.0.1 for the local console, plus --san values.
make_cert() {
  local names=("$1"); shift
  names+=(localhost 127.0.0.1 "$@")
  DURG_OPENSSL_IMAGE="durg-cms:${DURG_TAG}" bash "$DEST/scripts/tls-cert.sh" new "$DEST/tls" "${names[@]}"
}
# HTTPS only (2.6.5): settings for a host; used by install and when an older install is upgraded
https_env() {
  set_kv DURG_PUBLIC_HOST "$1"; set_kv APP_URL "https://$1"
  set_kv SESSION_SECURE_COOKIE true; set_kv DURG_TLS_PROFILE 1
  sed -i '/^HTTP_BIND=/d;/^HTTP_PORT=/d' .env
}
fix_env_perms() { sh "$DEST/scripts/security-env.sh" .env; chown 82:0 .env; chmod 660 .env; }
# shellcheck disable=SC1091
. "$DEST/scripts/durg-secctl.sh"
[ -f nginx/allow.conf ] || _s_write_allow

case "$ACTION" in
# ------------------------------------------------------------------ upgrade
upgrade)
  [ -f .env ] || die "no existing install in $DEST"
  say "Upgrading to ${DURG_VERSION} (data is kept)"
  cp -a .env ".env.bak-$(date +%Y%m%d%H%M%S)"
  set_kv DURG_TAG "$DURG_TAG"
  set_kv REVERB_APP_KEY "$REVERB_APP_KEY"   # must match this release's frontend
  set_kv APP_INSTALLED true
  grep -q '^APP_TIMEZONE=' .env || set_kv APP_TIMEZONE "$(host_tz)"   # 3.1: was UTC by default
  never_block_default
  grep -q '^FIREWALL_CA_BUNDLE=' .env || set_kv FIREWALL_CA_BUNDLE "$( [ -f compose.fleetca.yml ] && echo /etc/durg/fleet-ca.pem )"
  sed -i '/^DURG_MAP_TILE_URL=/d;/^DURG_MAP_ATTRIBUTION=/d' .env   # no map since 2.6.5
  if [ ! -f tls/cert.pem ]; then
    # plain HTTP (local/lan) or the old local-CA HTTPS mode: HTTPS with a self-signed certificate
    OLDHOST="$(grep '^DURG_PUBLIC_HOST=' .env | cut -d= -f2-)"
    [ -n "$OLDHOST" ] || OLDHOST="$(grep '^APP_URL=' .env | cut -d= -f2- | sed -E 's#^[a-z]+://##; s#[:/].*$##')"
    [ "$MODE" = https ] && OLDHOST="$HOST"
    [ -n "$OLDHOST" ] || OLDHOST=localhost
    # a "this computer only" install (plain HTTP on the loopback address) stays local
    OLDBIND="$(grep '^HTTP_BIND=' .env | cut -d= -f2-)"
    if [ "$MODE" != https ] && grep -q '^APP_URL=http://' .env && { [ -z "$OLDBIND" ] || [ "$OLDBIND" = 127.0.0.1 ]; }; then
      set_kv HTTPS_BIND 127.0.0.1
      echo "  this computer only (as before): https://$OLDHOST listens on 127.0.0.1; for other machines: --https <address>"
    fi
    say "Switching to HTTPS (self-signed certificate for $OLDHOST, as DURG-FW)"
    make_cert "$OLDHOST" "${SANS[@]}"
    https_env "$OLDHOST"
  elif [ "$MODE" = https ]; then
    die "an HTTPS certificate exists already; change the address with: durgctl url https://$HOST && durgctl cert --renew"
  fi
  bash "$DEST/scripts/tls-cert.sh" hsts "$DEST/tls"
  fix_env_perms
  loopback6
  durg_net_migrate durg-cms
  # shellcheck disable=SC2046
  dc $(profile_args) up -d --remove-orphans   # app container runs migrations on start
  ;;
# ------------------------------------------------------------------ restore
restore)
  [ -f .env ] && die "$DEST/.env exists — refusing to overwrite an existing install"
  say "Restoring from $RESTORE"
  TMP="$(mktemp -d)"; tar -xf "$RESTORE" -C "$TMP"
  install -m 0660 "$TMP/durg.env" .env
  set_kv DURG_TAG "$DURG_TAG"; set_kv REVERB_APP_KEY "$REVERB_APP_KEY"; fix_env_perms
  dc up -d db redis
  for i in $(seq 1 60); do dc exec -T db sh -c 'mysqladmin ping -uroot -p"$MYSQL_ROOT_PASSWORD" --silent' 2>/dev/null && break; sleep 2; done
  gunzip -c "$TMP/db.sql.gz" | dc exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE"'
  docker volume create durg-cms_storage >/dev/null
  docker run --rm --entrypoint sh -v durg-cms_storage:/s -v "$TMP":/b "durg-cms-web:${DURG_TAG}" \
    -c 'tar -xzf /b/storage.tgz -C /s && chown -R 82:82 /s'
  if [ -f "$TMP/enroll.tgz" ]; then          # enrollment keypair (durgctl enroll-keygen)
    [ -d sites/enroll ] && mv sites/enroll "sites/enroll.pre-restore-$(date +%Y%m%d-%H%M%S)"
    tar -xzf "$TMP/enroll.tgz" -C sites && chmod 700 sites/enroll && say "Enrollment keypair restored"
  fi
  if [ -f "$TMP/tls.tgz" ]; then             # web certificate (durgctl cert)
    tar -xzf "$TMP/tls.tgz" -C "$DEST" && say "Web certificate restored"
  elif [ ! -f tls/cert.pem ]; then
    RH="$(grep '^DURG_PUBLIC_HOST=' .env | cut -d= -f2-)"
    [ -n "$RH" ] || RH="$(grep '^APP_URL=' .env | cut -d= -f2- | sed -E 's#^[a-z]+://##; s#[:/].*$##')"
    make_cert "${RH:-localhost}" "${SANS[@]}"; https_env "${RH:-localhost}"; fix_env_perms
  fi
  rm -rf "$TMP"
  loopback6
  # shellcheck disable=SC2046
  dc $(profile_args) up -d
  ;;
# ------------------------------------------------------------------ install
install)
  [ -f .env ] && die "$DEST/.env exists — use --upgrade, or remove $DEST first"
  say "Creating configuration ($MODE mode)"
  cp "$BUNDLE/env.template" .env
  set_kv APP_KEY           "base64:$(head -c 32 /dev/urandom | base64)"
  set_kv DB_PASSWORD       "$(head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')"
  set_kv DB_ROOT_PASSWORD  "$(head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')"
  set_kv REVERB_APP_ID     "$(od -An -N3 -tu4 /dev/urandom | tr -d ' ')"
  set_kv REVERB_APP_SECRET "$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')"
  set_kv REVERB_APP_KEY    "$REVERB_APP_KEY"
  set_kv DURG_TAG          "$DURG_TAG"
  set_kv APP_TIMEZONE      "$(host_tz)"
  never_block_default
  sed -i '/^DURG_MAP_TILE_URL=/d;/^DURG_MAP_ATTRIBUTION=/d' .env
  https_env "$HOST"
  # this computer only: the proxy listens on the loopback address
  [ "$MODE" = local ] && set_kv HTTPS_BIND 127.0.0.1
  say "Creating the web certificate (self-signed, as DURG-FW)"
  make_cert "$HOST" "${SANS[@]}"
  fix_env_perms
  loopback6

  # The database schema is created when the app container starts; the
  # administrator is created afterwards in the browser at <address>/setup.
  # shellcheck disable=SC2046
  dc $(profile_args) up -d
  ;;
esac

# ------------------------------------------------------------------- 5. checks
say "Waiting for DURG-CMS to become healthy"
for i in $(seq 1 60); do
  [ "$(docker inspect -f '{{.State.Health.Status}}' durg-cms-app-1 2>/dev/null)" = healthy ] && break; sleep 3
done
dc ps

if command -v timedatectl >/dev/null && [ "$(timedatectl show -p NTPSynchronized --value 2>/dev/null)" != yes ]; then
  echo
  echo "WARNING: this clock is not NTP-synchronised. 2FA codes fail if the clock drifts"
  echo "         more than ~30 s. Point it at a local NTP server (e.g. your DURG-FW)."
fi

URL="$(grep '^APP_URL=' .env | cut -d= -f2-)"
say "Done — DURG-CMS ${DURG_VERSION}: $URL"
echo "Web certificate (self-signed, made on this host) - compare this fingerprint when the browser warns:"
bash "$DEST/scripts/tls-cert.sh" show "$DEST/tls" | grep -E 'fingerprint|names|IP|DNS' || true
echo "Use your organisation's certificate instead: sudo durgctl cert --import cert.pem key.pem"
if [ "$ACTION" = install ]; then
  echo "Create the administrator in a browser: $URL/setup"
  echo "Setup token (asked on that page): $(grep '^DURG_SETUP_TOKEN=' .env | cut -d= -f2-)   (again: sudo durgctl setup-token)"
fi
echo "Commission DURG-FW sites: $DEST/sites/README.md, then: sudo durgctl sites --privileges"
echo "Manage with: sudo durgctl status | logs | backup | stop | start | fleet-ca | url | cert"
echo "Security:    sudo durgctl security-audit | allow add <net> | enforce on | egress on   ($DEST/SECURITY-DURG.md)"
durg_sec egress reapply || true
