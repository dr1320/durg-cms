#!/usr/bin/env bash
# DURG-CMS web certificate, made like the DURG-FW web GUI certificate: self-signed, created on this host.
#   tls-cert.sh new  <tls-dir> <host> [extra names/IPs ...]   create (or replace) a self-signed certificate
#   tls-cert.sh show <tls-dir>                               subject, names, validity, SHA-256 fingerprint
#   tls-cert.sh import <tls-dir> <cert.pem> <key.pem>         use a certificate issued by your organisation
# <tls-dir>/cert.pem + key.pem are read by the HTTPS proxy. A self-signed certificate is marked with
# <tls-dir>/self-signed; HSTS is sent only without that mark (as DURG-FW: no HSTS with a self-signed
# certificate, a browser would refuse the site outright).
# Subject: C=$DURG_CERT_COUNTRY (IN), O=$DURG_CERT_ORG (DURG NGFW), OU=DURG-CMS, CN=<host>.
# openssl: the host's, or the one in the DURG-CMS image ($DURG_OPENSSL_IMAGE) when the host has none.
set -euo pipefail
die() { echo "tls-cert: $*" >&2; exit 1; }

if ! command -v openssl >/dev/null 2>&1; then
  [ -n "${DURG_OPENSSL_IMAGE:-}" ] || die "openssl not found (and DURG_OPENSSL_IMAGE not set)"
  openssl() { docker run --rm -i --user "$(id -u):$(id -g)" -v /tmp:/tmp -v "$PWD:$PWD" -w "$PWD" --entrypoint openssl "$DURG_OPENSSL_IMAGE" "$@"; }
fi

is_ip() { [[ "$1" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ || "$1" == *:*:* ]]; }

hsts_file() { # the proxy imports <tls-dir>/*.caddy: HSTS only for an imported (CA-issued) certificate
  if [ -f "$1/self-signed" ]; then
    printf '# no HSTS: self-signed certificate (as DURG-FW)\n' > "$1/hsts.caddy"
  else
    printf 'header Strict-Transport-Security "max-age=31536000"\n' > "$1/hsts.caddy"
  fi
  chmod 644 "$1/hsts.caddy"
}

show() {
  local d="$1"; [ -f "$d/cert.pem" ] || die "no certificate in $d"
  local c; c="$(openssl x509 -in "$d/cert.pem" -noout -subject -enddate -fingerprint -sha256 -ext subjectAltName 2>/dev/null || true)"
  printf '%s\n' "$c" | sed -e 's/^subject=/  subject: /' -e 's/^notAfter=/  valid until: /' \
    -e 's/^sha256 Fingerprint=/  SHA-256 fingerprint: /' -e 's/^SHA256 Fingerprint=/  SHA-256 fingerprint: /' \
    -e 's/^X509v3 Subject Alternative Name:.*/  names:/' -e 's/^ \{4,\}/    /'
  [ -f "$d/self-signed" ] && echo "  type: self-signed (made on this host; HSTS off)" || echo "  type: imported (HSTS on)"
}

case "${1:-}" in
  new)
    d="${2:?tls-dir}"; host="${3:?host name or IP}"; shift 3
    mkdir -p "$d"; chmod 755 "$d"
    names=("$host" "$@")
    san=""; declare -A seen=()
    for n in "${names[@]}"; do
      n="${n// /}"; [ -n "$n" ] || continue
      [ -n "${seen[$n]:-}" ] && continue; seen[$n]=1
      if is_ip "$n"; then san+="IP:$n,"; else san+="DNS:$n,"; fi
    done
    san="${san%,}"
    tmp="$(mktemp -d /tmp/durg-tls.XXXXXX)"; trap 'rm -rf "$tmp"' EXIT
    cn="$host"; [ "${#cn}" -le 64 ] || cn="${cn:0:64}"
    openssl req -x509 -newkey rsa:3072 -sha256 -days "${DURG_CERT_DAYS:-730}" -nodes \
      -keyout "$tmp/key.pem" -out "$tmp/cert.pem" \
      -subj "/C=${DURG_CERT_COUNTRY:-IN}/O=${DURG_CERT_ORG:-DURG NGFW}/OU=DURG-CMS/CN=${cn}" \
      -addext "subjectAltName=${san}" \
      -addext "basicConstraints=critical,CA:FALSE" \
      -addext "keyUsage=critical,digitalSignature,keyEncipherment" \
      -addext "extendedKeyUsage=serverAuth" >/dev/null 2>&1 || die "openssl could not create the certificate"
    install -m 600 "$tmp/key.pem" "$d/key.pem"
    install -m 644 "$tmp/cert.pem" "$d/cert.pem"
    : > "$d/self-signed"
    printf '%s\n' "${!seen[@]}" | sort > "$d/names"; chmod 644 "$d/names"   # reused by durgctl cert --renew
    hsts_file "$d"
    echo "Self-signed certificate created for: ${san//DNS:/}" | sed 's/IP://g'
    show "$d" ;;
  import)
    d="${2:?tls-dir}"; c="${3:?cert.pem}"; k="${4:?key.pem}"
    [ -f "$c" ] && [ -f "$k" ] || die "certificate or key file not found"
    openssl x509 -in "$c" -noout >/dev/null 2>&1 || die "$c is not a PEM certificate"
    openssl x509 -in "$c" -noout -text | grep -q "CA:TRUE" && die "$c is a CA certificate; give the server certificate"
    [ "$(openssl x509 -in "$c" -noout -pubkey | openssl sha256)" = "$(openssl pkey -in "$k" -pubout | openssl sha256)" ] \
      || die "the key does not belong to the certificate"
    openssl x509 -in "$c" -noout -checkend 0 >/dev/null || die "the certificate has expired"
    mkdir -p "$d"; chmod 755 "$d"
    install -m 600 "$k" "$d/key.pem"
    install -m 644 "$c" "$d/cert.pem"     # may hold the chain (server certificate first)
    rm -f "$d/self-signed"
    hsts_file "$d"
    echo "Certificate imported."
    show "$d" ;;
  show)
    show "${2:?tls-dir}" ;;
  hsts)  # internal: rewrite hsts.caddy from the self-signed mark
    hsts_file "${2:?tls-dir}" ;;
  *) sed -n '2,10p' "$0"; exit 1 ;;
esac
