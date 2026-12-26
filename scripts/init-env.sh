#!/usr/bin/env bash
# Creates .env for DURG-CMS with freshly generated secrets.
#   bash scripts/init-env.sh                       # this desktop only: http://localhost:8080
#   bash scripts/init-env.sh lan 192.168.1.50      # other LAN machines: http://<ip>:8080
#   bash scripts/init-env.sh https cms.example.com [email]   # HTTPS via Caddy
set -euo pipefail
cd "$(dirname "$0")/.."

MODE="${1:-local}"
HOST="${2:-localhost}"
EMAIL="${3:-internal}"

[ -f .env ] && { echo ".env already exists — refusing to overwrite."; exit 1; }
command -v openssl >/dev/null || { echo "openssl is required"; exit 1; }

cp .env.docker.example .env
set_kv() { sed -i.bak "s|^$1=.*|$1=$2|" .env && rm -f .env.bak; }

set_kv APP_KEY           "base64:$(openssl rand -base64 32)"
set_kv DB_PASSWORD       "$(openssl rand -hex 24)"
set_kv DB_ROOT_PASSWORD  "$(openssl rand -hex 24)"
set_kv REVERB_APP_ID     "$(od -An -N3 -tu4 /dev/urandom | tr -d ' ')"
set_kv REVERB_APP_KEY    "$(openssl rand -hex 16)"
set_kv REVERB_APP_SECRET "$(openssl rand -hex 32)"

case "$MODE" in
  local) ;;
  lan)
    set_kv HTTP_BIND 0.0.0.0
    set_kv DURG_PUBLIC_HOST "$HOST"
    set_kv APP_URL "http://${HOST}:8080" ;;
  https)
    set_kv DURG_PUBLIC_HOST "$HOST"
    set_kv APP_URL "https://${HOST}"
    set_kv DURG_TLS "$EMAIL"
    set_kv SESSION_SECURE_COOKIE true ;;
  *) echo "Unknown mode: $MODE (use local | lan | https)"; exit 1 ;;
esac

# Carry over any settings upstream expects that aren't covered above
if [ -f .env.example ]; then
  printf '\n# ---- From upstream .env.example (review) ----\n' >> .env
  grep -E '^[A-Z0-9_]+=' .env.example | while IFS= read -r line; do
    key="${line%%=*}"
    case "$key" in VITE_*) continue ;; esac   # frontend values are build args
    grep -q "^${key}=" .env || echo "$line" >> .env
  done
fi

# The app container (uid 82, www-data in Alpine) must be able to write .env;
# your user keeps read/write through the group.
if [ "${DURG_ENV_NOCHOWN:-0}" = 1 ]; then
  chmod 600 .env          # Docker Desktop: containers see your files as root
else
  chmod 660 .env
  if [ "$(id -u)" -eq 0 ]; then chown 82:"${SUDO_GID:-0}" .env
  else sudo chown 82:"$(id -g)" .env; fi
fi

echo "Created .env ($MODE mode, host: $HOST)."
