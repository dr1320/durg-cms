#!/bin/sh
# Brings a DURG-CMS .env up to the security baseline (kit 2.4). Used by offline/install.sh
# (install, update, restore) and the offline install.sh. Never changes an address,
# APP_KEY or database secret; idempotent.
#   sh scripts/security-env.sh /path/to/.env
set -eu
ENV="${1:?usage: security-env.sh <.env>}"
[ -f "$ENV" ] || { echo "no $ENV"; exit 1; }
rnd() { head -c "$1" /dev/urandom | od -An -tx1 | tr -d ' \n'; }
get() { sed -n "s/^$1=//p" "$ENV" | tail -n 1; }
put() {  # keep the file (same inode: bind mounts and ownership stay)
  if grep -q "^$1=" "$ENV"; then
    tmp="$(sed "s|^$1=.*|$1=$2|" "$ENV")"; printf '%s\n' "$tmp" > "$ENV"
  else printf '%s=%s\n' "$1" "$2" >> "$ENV"; fi
  echo "  .env: $1 $3"
}
r="$(get REDIS_PASSWORD)"
case "$r" in ""|null|NULL) put REDIS_PASSWORD "$(rnd 24)" "generated (Redis now requires a password)" ;; esac
[ -n "$(get DURG_SETUP_TOKEN)" ] || put DURG_SETUP_TOKEN "$(rnd 12)" "generated (needed once, to create the first administrator)"
case "$(get SESSION_LIFETIME)" in ""|120) put SESSION_LIFETIME 20 "= 20 (idle sign-out after 20 minutes, as DURG-FW)" ;; esac
[ -n "$(get SESSION_SAME_SITE)" ] || put SESSION_SAME_SITE strict "= strict"
[ "$(get APP_DEBUG)" = true ] && put APP_DEBUG false "= false (no debug pages)"
[ "$(get LOG_LEVEL)" = debug ] && put LOG_LEVEL info "= info"
if ! grep -q '^# ---- DURG-CMS security' "$ENV"; then
  cat >> "$ENV" <<'TXT'

# ---- DURG-CMS security (counterparts of the DURG-FW hardening; see SECURITY-DURG.md)
# Sign-in: CAPTCHA, lockout after failures per address, password policy, 2FA requirement
#DURG_LOGIN_CAPTCHA=1
#DURG_LOGIN_MAX_FAILURES=5
#DURG_LOGIN_WINDOW_MINUTES=10
#DURG_LOGIN_BLOCK_MINUTES=10
#DURG_PW_MIN_LENGTH=12
#DURG_PW_COMPLEXITY=1
#DURG_PW_FORCE_CHANGE=1
#DURG_REQUIRE_2FA=off              # off | admins | all (enable once administrators have enrolled)
# Transport and uploads
#DURG_HSTS=0                       # 1 only with a certificate every browser trusts
#DURG_MAX_UPLOAD_MB=25
#DURG_LOGO_MAX_KB=512
#DURG_LOGO_MAX_PIXELS=1000
#DURG_RESTORE_MAX_MB=16
# Audit trail
#DURG_AUDIT=1
#DURG_AUDIT_DAYS=365
#DURG_AUDIT_STDERR=0               # 1 = also to the container log (set by durgctl syslog)
# Network: the HTTPS proxy's fixed address; internal networks for durgctl egress on
#DURG_NET_SUBNET=172.31.250.0/24
#DURG_PROXY_IP=172.31.250.10
#DURG_INTERNAL_NETS=10.0.0.0/8 172.16.0.0/12 192.168.0.0/16
TXT
  echo "  .env: DURG-CMS security settings listed (commented defaults)"
fi
exit 0
