#!/bin/sh
# DURG-CMS enrollment keypair. Run through:  durgctl enroll-keygen [--show|--test|--force]
#
# DURG-FW units (kit .46+) encrypt their enrollment file (API key and secret) to
# this keypair's CERTIFICATE, which is built into the DURG-FW image as
# CMS_ENROLL_CERT. Only this DURG-CMS host holds the PRIVATE KEY, so a lost USB
# stick or an intercepted file is useless to anyone else.
#
#   <sites>/enroll/cms-enroll.crt   certificate: copy to the DURG-FW build host
#   <sites>/enroll/cms-enroll.key   private key: never leaves this host (and its backups)
#   <sites>/enroll/old-<date>/      previous keypairs, kept to read older enrollment files
#
# usage: enroll-keygen.sh <sites-dir> [--show | --test | --force]
set -eu
SITES="${1:?usage: enroll-keygen.sh <sites-dir> [--show|--test|--force]}"; shift
ARG="${1:-}"
DIR="$SITES/enroll"; KEY="$DIR/cms-enroll.key"; CRT="$DIR/cms-enroll.crt"
KEYBITS=3072; DAYS=3650

# openssl from the host, or from the DURG-CMS image when the host has none
if ! command -v openssl >/dev/null 2>&1; then
  IMG="${DURG_OPENSSL_IMAGE:-}"
  [ -n "$IMG" ] && command -v docker >/dev/null 2>&1 || {
    echo "openssl is not installed on this host. Install it from the distribution media (dnf install openssl)."; exit 1; }
  ROOT="$(cd "$SITES" && pwd)"
  openssl() { docker run --rm -i --user "$(id -u):$(id -g)" -v "$ROOT:$ROOT" -w "$PWD" --entrypoint openssl "$IMG" "$@"; }
fi

show() {
  echo "Certificate: $CRT"
  openssl x509 -in "$CRT" -noout -subject -enddate | sed 's/^/  /'
  echo "  SHA-256 fingerprint: $(openssl x509 -in "$CRT" -noout -fingerprint -sha256 | cut -d= -f2)"
  if [ -f "$KEY" ]; then echo "Private key: $KEY ($(stat -c '%a' "$KEY" 2>/dev/null || echo '?'))"
  else echo "Private key: MISSING — enrollment files cannot be read on this host"; fi
}

# Encrypts a sample record exactly as durg-cms-enroll does on DURG-FW, then decrypts it here.
selftest() {
  [ -f "$CRT" ] && [ -f "$KEY" ] || { echo "No keypair in $DIR — run: durgctl enroll-keygen"; exit 1; }
  # certificate and private key must belong together
  a="$(openssl x509 -in "$CRT" -noout -pubkey | openssl pkey -pubin -outform der | openssl dgst -sha256 | awk '{print $NF}')"
  b="$(openssl pkey -in "$KEY" -pubout -outform der | openssl dgst -sha256 | awk '{print $NF}')"
  [ "$a" = "$b" ] || { echo "FAIL: $CRT does not match $KEY"; exit 1; }
  t="$DIR/.selftest.$$"; mkdir -p "$t"; trap 'rm -rf "$t"' EXIT
  printf 'format=durg-cms-enroll/1\nsite_id=selftest\nkey=SELFTEST\nsecret=SELFTEST\n' > "$t/record.txt"
  openssl cms -encrypt -aes256 -binary -outform DER -in "$t/record.txt" -out "$t/record.p7m" "$CRT"
  openssl cms -decrypt -inform DER -binary -inkey "$KEY" -recip "$CRT" -in "$t/record.p7m" -out "$t/out.txt"
  cmp -s "$t/record.txt" "$t/out.txt" || { echo "FAIL: decrypted record differs"; exit 1; }
  echo "Self-test OK: key and certificate match; a record encrypted the DURG-FW way decrypts here."
}

case "$ARG" in
  --show) [ -f "$CRT" ] || { echo "No enrollment keypair yet — run: durgctl enroll-keygen"; exit 1; }; show; exit 0 ;;
  --test) selftest; exit 0 ;;
  ""|--force) ;;
  *) echo "usage: durgctl enroll-keygen [--show | --test | --force]"; exit 1 ;;
esac

if [ -f "$KEY" ] || [ -f "$CRT" ]; then
  if [ "$ARG" != --force ]; then
    show
    echo
    echo "A keypair already exists; nothing changed. Every DURG-FW image built with this"
    echo "certificate depends on it. To replace it anyway: durgctl enroll-keygen --force"
    exit 1
  fi
  old="$DIR/old-$(date +%Y%m%d-%H%M%S)"
  mkdir -p "$old"; mv "$KEY" "$CRT" "$old/" 2>/dev/null || true; chmod 700 "$old"
  echo "Previous keypair kept in $old (still needed to read enrollment files made for it)."
  echo "DURG-FW images built with the old certificate keep producing files only that key can read:"
  echo "rebuild them with the new certificate."
fi

mkdir -p "$DIR"; chmod 700 "$DIR"
host="$(hostname -s 2>/dev/null | tr -cd 'A-Za-z0-9._-' || true)"
cfg="$DIR/.req.$$.cnf"
cat > "$cfg" <<EOF
[req]
distinguished_name = dn
prompt = no
x509_extensions = v3
[dn]
O = DURG
OU = DURG-CMS
CN = DURG-CMS enrollment (${host:-cms}) $(date +%Y-%m)
[v3]
basicConstraints = critical, CA:FALSE
keyUsage = critical, keyEncipherment, dataEncipherment
subjectKeyIdentifier = hash
EOF
( umask 077
  openssl req -x509 -new -newkey "rsa:$KEYBITS" -nodes -sha256 -days "$DAYS" \
    -config "$cfg" -keyout "$KEY" -out "$CRT" 2>/dev/null )
rm -f "$cfg"
chmod 600 "$KEY"; chmod 644 "$CRT"

echo "Created the DURG-CMS enrollment keypair (RSA $KEYBITS, valid $((DAYS / 365)) years)."
echo
show
echo
selftest
cat <<EOF

Next steps
  1. Copy ONLY the certificate to the DURG-FW build host:
       $CRT  ->  /root/durg-keys/cms-enroll.crt
     and set in durg-fw.conf:  CMS_ENROLL_CERT="/root/durg-keys/cms-enroll.crt"
     Confirm the fingerprint above on the build host:  openssl x509 -in cms-enroll.crt -noout -fingerprint -sha256
  2. The private key stays here. It is included in "durgctl backup"; also keep one
     offline copy (encrypted USB in a safe). If it is lost, enrollment files made
     for this certificate cannot be read.
  3. Keep this host's disk encrypted: the key is stored unencrypted (mode 600) so
     enrollment files can be imported without a passphrase.
EOF
