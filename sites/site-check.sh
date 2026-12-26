#!/bin/sh
# DURG-FW fleet pre-flight check, run on the DURG-CMS host with:  durgctl sites [--privileges]
# For each site in sites.csv: reachability, TLS (pin or fleet CA), certificate
# expiry, API key, product (DURG-FW) and version against the fleet baseline,
# clock difference, API-user expiry, and optionally every DURG-CMS privilege.
#
# sites.csv:  site_id,name,location,mgmt_url,api_user_expires,hostname,tunnel_ip,site_type
#             (the DURG-FW kit .46 manifest; the older 5-column form without the
#             last three columns is still read)
# pins.csv             optional: site_id,pin_sha256 recorded by durgctl enroll-import;
#                      a live certificate with a different key is reported as PIN
# keys/<site_id>.txt   API key file of the durg-cms user (key=... / secret=...)
# baseline.txt         optional: expected version, e.g. 4.0.119 (DURG-FW 26.7.4_119 and later) or 26.7.4_118
# fleet-ca.pem         optional: internal CA that signs every DURG-FW GUI certificate
set -u
DIR="${SITES_DIR:-/sites}"
CSV="$DIR/sites.csv"; PROBES=0
for a in "$@"; do case "$a" in --privileges) PROBES=1 ;; *.csv) CSV="$a" ;; esac; done
API_PATH="${API_PATH:-/api/diagnostics/system/system_information}"
CA="$DIR/fleet-ca.pem"; [ -s "$CA" ] || CA=""
BASELINE="${DURG_EXPECTED_VERSION:-}"
[ -z "$BASELINE" ] && [ -f "$DIR/baseline.txt" ] && BASELINE="$(grep -v '^[[:space:]]*#' "$DIR/baseline.txt" | head -1 | tr -d ' \r')"
[ -f "$CSV" ] || { echo "No $CSV — copy sites.csv.example to sites.csv and edit it."; exit 1; }
HDR="$(grep -v '^[[:space:]]*#' "$CSV" | grep -v '^[[:space:]]*$' | head -1 | tr -d '\r ')"
case "$HDR" in
  site_id,name,location,mgmt_url,api_user_expires,hostname,tunnel_ip,site_type) ;;
  site_id,name,location,mgmt_url|site_id,name,location,mgmt_url,api_user_expires)
    echo "Note: $CSV uses the old 5-column header; DURG-FW kit .46 (durg-cms-enroll, durg-cms-peers.sh) needs"
    echo "      site_id,name,location,mgmt_url,api_user_expires,hostname,tunnel_ip,site_type"; echo ;;
  *) echo "$CSV: first row must be the header site_id,name,location,mgmt_url,api_user_expires,hostname,tunnel_ip,site_type"; exit 1 ;;
esac
PINS="$DIR/pins.csv"
# DURG-FW kit .47: the privilege tier is chosen per enrollment and recorded by enroll-import
TIERS="$DIR/tiers.csv"; PCSV="$DIR/durg-cms-privileges.csv"
tier_of() { [ -f "$TIERS" ] && awk -F, -v id="$1" '$1 == id { t = $2 } END { print t }' "$TIERS" | tr -d '\r '; }
# monitor_priv KEY: 0 when KEY belongs to the monitor tier
monitor_priv() { [ -f "$PCSV" ] && awk -F, -v k="$1" 'NR > 1 && $1 == "monitor" && $2 == k { f = 1 } END { exit !f }' "$PCSV"; }
mkdir -p "$DIR/certs" "$DIR/reports"
STAMP="$(date +%Y%m%d-%H%M%S)"
REPORT="$DIR/reports/site-check-$STAMP.csv"
PRIVREP="$DIR/reports/privileges-$STAMP.csv"
NOW="$(date +%s)"
echo "site_id,name,location,mgmt_url,tls,cert_expiry,pin_sha256,api,product,version,clock_skew_s,api_user_expires,result" > "$REPORT"
[ "$PROBES" = 1 ] && echo "site_id,privilege,gui_name,endpoint,http,status" > "$PRIVREP"

echo "Fleet baseline: ${BASELINE:-(none — create sites/baseline.txt, e.g. 4.0.119)}"
echo "TLS trust:      $([ -n "$CA" ] && echo "fleet CA ($CA) + key pin" || echo "key pin per site (sites/certs/<site_id>.crt)")"
echo
printf '%-8s %-14s %-7s %-6s %-5s %-8s %-12s %-5s %-10s %s\n' SITE NAME TLS CERT API PRODUCT VERSION SKEW USER-EXP RESULT

epoch_of() {  # HTTP date or YYYY-MM-DD -> epoch (busybox date, then GNU date)
  case "$1" in
    [0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]) date -d "$1" +%s 2>/dev/null || date -D '%Y-%m-%d' -d "$1" +%s 2>/dev/null ;;
    *) d="$(echo "$1" | sed 's/ GMT$//')"
       TZ=UTC date -D '%a, %d %b %Y %H:%M:%S' -d "$d" +%s 2>/dev/null || date -d "$1" +%s 2>/dev/null ;;
  esac
}

grep -v '^[[:space:]]*#' "$CSV" | grep -v '^[[:space:]]*$' | tail -n +2 | tr -d '\r' | while IFS=, read -r id name loc url uexp _hn _tip _stype _rest; do
  [ -z "${id:-}" ] && continue
  url="$(echo "$url" | tr -d ' ')"; url="${url%/}"; uexp="$(echo "${uexp:-}" | tr -d ' ')"
  hostport="$(echo "$url" | sed -E 's#^https?://##; s#/.*$##')"
  host="${hostport%:*}"; port=443; [ "$hostport" != "$host" ] && port="${hostport##*:}"
  crt="$DIR/certs/$id.crt"; tmp="/tmp/site-$id.$$"
  tls=FAIL cert=- pin=- api=- prod=- ver=- skew=- uex=- result=FAIL

  if timeout 10 openssl s_client -connect "$host:$port" -servername "$host" </dev/null 2>/dev/null \
       | openssl x509 -outform PEM > "$crt" 2>/dev/null && [ -s "$crt" ]; then
    tls=PIN
    if [ -n "$CA" ]; then
      case "$host" in *[!0-9.]*) chk="-verify_hostname $host" ;; *) chk="-verify_ip $host" ;; esac
      # shellcheck disable=SC2086
      if openssl verify -CAfile "$CA" $chk "$crt" >/dev/null 2>&1; then tls=CA; else tls=CA-BAD; fi
    fi
    if ! openssl x509 -in "$crt" -noout -checkend 0 >/dev/null; then cert=EXPIRD
    elif ! openssl x509 -in "$crt" -noout -checkend 2592000 >/dev/null; then cert="<30d"
    else cert=OK; fi
    pin="$(openssl x509 -in "$crt" -pubkey -noout | openssl pkey -pubin -outform der 2>/dev/null \
           | openssl dgst -sha256 -binary | openssl enc -base64)"
    # key recorded at enrollment (durgctl enroll-import): a different key now is a red flag
    pinexp=""; [ -f "$PINS" ] && pinexp="$(awk -F, -v id="$id" '$1 == id { p = $2 } END { print p }' "$PINS" | tr -d '\r ')"
    [ -n "$pinexp" ] && [ "$pinexp" != "$pin" ] && tls=PIN-BAD

    keyf="$DIR/keys/$id.txt"
    if [ "$tls" = PIN-BAD ]; then api=SKIP     # never send the API key to a certificate we did not enroll
    elif [ -f "$keyf" ]; then
      k="$(sed -n 's/^key=//p' "$keyf" | tr -d '\r')"; s="$(sed -n 's/^secret=//p' "$keyf" | tr -d '\r')"
      if [ "$tls" = CA ]; then trust="--cacert $CA"; else trust="-k --pinnedpubkey sha256//$pin"; fi
      # shellcheck disable=SC2086
      api="$(curl -sS $trust --max-time 15 -u "$k:$s" -D "$tmp.hdr" -o "$tmp.body" -w '%{http_code}' "$url$API_PATH" 2>/dev/null || echo ERR)"
      v0="$(tr -d '\n' < "$tmp.body" 2>/dev/null | sed -n 's/.*"versions":[[:space:]]*\[[[:space:]]*"\([^"]*\)".*/\1/p')"
      if [ -n "$v0" ]; then prod="${v0%% *}"; ver="${v0#* }"; ver="${ver%-amd64}"; ver="${ver%-aarch64}"; fi
      if [ "$api" = 200 ]; then
        # DURG-CMS 2.6.1: DURG-FW shows a short display version (e.g. "4"); the release to compare with the
        # baseline is CORE_PKGVERSION (e.g. 26.7.4_112) from firmware/info (a monitor-tier privilege too)
        # shellcheck disable=SC2086
        # DURG-CMS 2.8.2: from DURG-FW 26.7.4_119 the unit's product version is major.minor.build (4.0.119)
        # and is compared instead (the same rule as the web application)
        # shellcheck disable=SC2086
        fwi="$(curl -sS $trust --max-time 20 -u "$k:$s" "$url/api/core/firmware/info" 2>/dev/null | tr -d '\n')"
        rel="$(printf '%s' "$fwi" | sed -n 's/.*"CORE_PKGVERSION":[[:space:]]*"\([^"]*\)".*/\1/p')"
        pv="$(printf '%s' "$fwi" | sed -n 's/.*"product_version":[[:space:]]*"\([^"]*\)".*/\1/p')"
        if printf '%s' "$pv" | grep -qE '^[0-9]+\.[0-9]+\.[0-9]+$'; then ver="$pv"; elif [ -n "$rel" ]; then ver="$rel"; fi
      fi
      hd="$(sed -n 's/^[Dd]ate: //p' "$tmp.hdr" 2>/dev/null | tr -d '\r')"
      if [ -n "$hd" ]; then e="$(epoch_of "$hd")"; [ -n "$e" ] && skew=$(( e - $(date +%s) )); fi

      if [ "$PROBES" = 1 ] && [ "$api" = 200 ]; then
        stier="$(tier_of "$id")"
        grep -v '^#' "$DIR/privilege-probes.txt" | while IFS='|' read -r pk pn pe; do
          [ -z "$pk" ] && continue
          # a monitor-tier site is only expected to hold the monitor privileges
          if [ "$stier" = monitor ] && ! monitor_priv "$pk"; then continue; fi
          # shellcheck disable=SC2086
          c="$(curl -sS $trust --max-time 15 -u "$k:$s" -o /dev/null -w '%{http_code}' "$url$pe" 2>/dev/null || echo ERR)"
          case "$c" in 200) st=OK ;; 403) st=MISSING ;; 404) st=NOT-INSTALLED ;; *) st=ERROR ;; esac
          echo "$id,$pk,$pn,$pe,$c,$st" >> "$PRIVREP"
          sleep 0.2       # stay far below DURG-FW's management rate limit (120 new connections / 10 s)
        done
      fi
      rm -f "$tmp.hdr" "$tmp.body"
    else api=NOKEY; fi
  fi

  if [ -n "$uexp" ]; then
    ue="$(epoch_of "$uexp")"
    if [ -z "$ue" ]; then uex=BAD-DATE
    elif [ "$ue" -le "$NOW" ]; then uex=EXPIRED
    elif [ $(( (ue - NOW) / 86400 )) -le 30 ]; then uex="$(( (ue - NOW) / 86400 ))d"
    else uex=OK; fi
  fi

  case "$api" in
    200) result=OK ;;
    401) result=AUTH ;;
    403) result=PRIV ;;
    NOKEY) result=TLS-ONLY ;;
  esac
  [ "$tls" = CA-BAD ] && result=CA
  [ "$tls" = PIN-BAD ] && result=PIN
  [ "$cert" = EXPIRD ] && result=CERT
  if [ "$result" = OK ]; then
    [ "$prod" != "DURG-FW" ] && result=PRODUCT
    [ -n "$BASELINE" ] && [ "$ver" != "$BASELINE" ] && [ "$result" = OK ] && result=VERSION
    if [ "$skew" != "-" ]; then a=${skew#-}; [ "$a" -gt 60 ] && [ "$result" = OK ] && result=CLOCK; fi
    case "$uex" in EXPIRED) result=USER-EXP ;; [0-9]*d) [ "$result" = OK ] && result=USER-SOON ;; esac
    if [ "$PROBES" = 1 ] && [ "$result" = OK ] && grep -q "^$id,.*,MISSING\$" "$PRIVREP"; then result=PRIVS; fi
  fi

  printf '%-8s %-14.14s %-7s %-6s %-5s %-8.8s %-12.12s %-5s %-10s %s\n' "$id" "$name" "$tls" "$cert" "$api" "$prod" "$ver" "$skew" "$uex" "$result"
  echo "$id,$name,$loc,$url,$tls,$cert,$pin,$api,$prod,$ver,$skew,${uexp:-},$result" >> "$REPORT"
done

if [ "$PROBES" = 1 ] && [ -s "$PRIVREP" ]; then
  echo
  echo "Privileges (one read-only request per privilege of the durg-cms group):"
  awk -F, 'NR>1 { if (!($1 in t)) o[++n]=$1; t[$1]++; if ($6=="OK") ok[$1]++; if ($6=="NOT-INSTALLED") ni[$1]++
                   if ($6=="MISSING") { m[$1]++; ml[$1]=ml[$1] "\n      - " $3 } }
           END { for (i=1;i<=n;i++) { s=o[i]; printf "  %-8s %d/%d granted%s%s\n", s, ok[s]+0, t[s],
                   (ni[s] ? ", " ni[s] " not installed" : ""), (m[s] ? ", MISSING:" ml[s] : "") } }' "$PRIVREP"
  echo "  NOT-INSTALLED = the feature's plugin is not on that firewall (not a privilege problem)."
fi

cat <<TXT

Report: $REPORT$( [ "$PROBES" = 1 ] && printf '\nPrivileges: %s' "$PRIVREP")
Certificates for upload: $DIR/certs/<site_id>.crt (not needed in fleet-CA mode)

Before trusting a pin, compare it with the firewall console (Shell):
  openssl x509 -in /usr/local/etc/lighttpd_webgui/cert.pem -pubkey -noout | openssl pkey -pubin -outform der | openssl dgst -sha256 -binary | openssl enc -base64

RESULT  OK ready | TLS-ONLY no key file | AUTH key rejected | PRIV key valid, durg-cms group lacks "Lobby: Dashboard"
        PRIVS durg-cms group lacks privileges (see list above; sites/durg-cms-privileges.csv)
        PRODUCT not a DURG-FW build | VERSION differs from baseline | CLOCK >60 s skew | CERT expired
        CA certificate not issued by fleet-ca.pem for this address | USER-EXP / USER-SOON API user expired / <=30 days
        PIN the firewall's certificate key differs from the one in its enrollment file (sites/pins.csv):
            a re-issued certificate (re-enroll, or remove its line from pins.csv) or someone in the path
        FAIL unreachable — if this site worked before, DURG-FW may have locked this host out of its
             management ports (rate limit or failed logins). On that firewall's console:
               durg-ratelimit why <this host's address>      durg-ratelimit unlock <address>
             Prevent it once per site:  durg-ratelimit exempt add <address>
                                        durg-ratelimit allow add  <address>   (before "enforce on")
TXT
