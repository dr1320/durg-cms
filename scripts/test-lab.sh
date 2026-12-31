#!/usr/bin/env bash
# DURG-CMS test lab: DURG-CMS with three simulated DURG-FW units on this computer. For tests only: it never touches a
# real firewall, and everything lives in one temporary folder. Listens on 127.0.0.1 only.
#
#   bash scripts/test-lab.sh start        prepare and start; prints the address and the accounts
#   bash scripts/test-lab.sh test         run the end-to-end tests against it (about 4 minutes)
#   bash scripts/test-lab.sh state        what each simulated unit has received
#   bash scripts/test-lab.sh reset        simulated units back to their first state
#   bash scripts/test-lab.sh stop         stop everything and delete the folder
#
# Needs PHP 8.4.1+ (LAB_IGNORE_PHP=1 allows an older one) with curl, sqlite and pcntl, composer, Node.js 22, python3 and openssl.
# LAB_DIR (default: durg-lab in the temporary folder) and LAB_PORT (8088) can be set. On Windows use WSL.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
export LAB_DIR="${LAB_DIR:-${TMPDIR:-/tmp}/durg-lab}"
PORT="${LAB_PORT:-8088}"
UNITS="9441 9442 9443"
die() { echo "test-lab: $*" >&2; exit 1; }
stop() {
  [ -f "$LAB_DIR/pids" ] || return 0
  while read -r p; do kill -- "-$p" 2>/dev/null || kill "$p" 2>/dev/null || true; done < "$LAB_DIR/pids"
  rm -f "$LAB_DIR/pids"
}
run() { setsid "$@" >> "$LAB_DIR/log/$LOG.log" 2>&1 & echo $! >> "$LAB_DIR/pids"; }

case "${1:-}" in
start)
  for t in php composer npm python3 openssl git tar curl setsid; do command -v "$t" >/dev/null || die "$t is required"; done
  php -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);' || [ "${LAB_IGNORE_PHP:-}" = 1 ] || die "PHP 8.4.1 or later is required"
  [ ! -e "$LAB_DIR" ] || [ -f "$LAB_DIR/.durg-lab" ] || die "$LAB_DIR exists and is not a test lab"
  stop; rm -rf "$LAB_DIR"; mkdir -p "$LAB_DIR/app" "$LAB_DIR/log"; chmod 700 "$LAB_DIR"; touch "$LAB_DIR/.durg-lab"
  echo "== copy, packages and pages (a few minutes)"
  (cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' f; do [ -e "$f" ] && printf '%s\0' "$f"; done | tar --null -T - -cf -) | tar -xf - -C "$LAB_DIR/app"
  cd "$LAB_DIR/app"
  IGN=(); [ "${LAB_IGNORE_PHP:-}" = 1 ] && IGN=(--ignore-platform-reqs)
  export COMPOSER_ALLOW_SUPERUSER=1
  mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
  if [ -n "${LAB_VENDOR:-}" ]; then cp -R "$LAB_VENDOR" vendor; composer dump-autoload -q "${IGN[@]}" 2>/dev/null
  else composer install -q --no-interaction --prefer-dist "${IGN[@]}"; fi
  npm ci --no-audit --no-fund --loglevel=error >/dev/null
  npm run build >/dev/null
  # the image build adds this library (docker/Dockerfile.offline)
  (mkdir -p "$LAB_DIR/pkg" public/vendor/sweetalert2 && cd "$LAB_DIR/pkg" && npm pack --silent sweetalert2@11 >/dev/null && tar -xzf sweetalert2-*.tgz)
  cp "$LAB_DIR/pkg/package/dist/sweetalert2.all.min.js" public/vendor/sweetalert2/
  echo "== database, accounts, simulated units"
  LAB_PASSWORD="Lab-$(openssl rand -hex 8)"; LAB_KEY="$(openssl rand -hex 20)"; LAB_SECRET="$(openssl rand -hex 20)"
  export LAB_PASSWORD LAB_KEY LAB_SECRET
  : > "$LAB_DIR/lab.sqlite"
  cp .env.example .env
  cat >> .env <<ENV

APP_NAME="DURG-CMS test lab"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:$PORT
APP_KEY=base64:$(openssl rand -base64 32)
DB_CONNECTION=sqlite
DB_DATABASE=$LAB_DIR/lab.sqlite
QUEUE_CONNECTION=database
CACHE_STORE=file
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=false
BROADCAST_CONNECTION=log
MAIL_MAILER=log
DURG_SAFE_APPLY_SECONDS=120
DURG_LOGIN_CAPTCHA=0
DB_BUSY_TIMEOUT=10000
DB_JOURNAL_MODE=WAL
DB_TRANSACTION_MODE=IMMEDIATE
ENV
  openssl req -x509 -newkey rsa:2048 -nodes -days 30 -subj "/CN=simulated-unit" -keyout "$LAB_DIR/unit.key" -out "$LAB_DIR/unit.crt" 2>/dev/null
  php artisan migrate --force > "$LAB_DIR/log/migrate.log" 2>&1 || { tail -20 "$LAB_DIR/log/migrate.log"; die "the migrations failed"; }
  php tests/lab/seed.php || die "the accounts could not be made"
  for p in $UNITS; do
    LOG="unit-$p" run python3 tests/lab/unit.py "$p" tests/Fixtures/durgfw-config.xml "$LAB_DIR/unit.crt" "$LAB_DIR/unit.key" "$LAB_KEY" "$LAB_SECRET" "$([ "$p" = 9443 ] && echo 143 || echo 144)"
  done
  LOG=web run env PHP_CLI_SERVER_WORKERS=4 php artisan serve --no-reload --host=127.0.0.1 --port="$PORT"
  for _ in 1 2; do LOG=queue run php artisan queue:work --tries=1 --timeout=85 --sleep=1; done
  LOG=schedule run php artisan schedule:work
  for _ in $(seq 1 30); do curl -fs -o /dev/null "http://127.0.0.1:$PORT/login" && break; sleep 1; done
  curl -fs -o /dev/null "http://127.0.0.1:$PORT/login" || { tail -20 "$LAB_DIR/log/web.log"; die "DURG-CMS did not start"; }
  { echo "DURG-CMS:  http://127.0.0.1:$PORT"
    echo "Password of every account: $LAB_PASSWORD"
    echo "Accounts:  admin1, admin2 (global), groupadmin, operator, readonly (Lab group), stranger (Other group), each @lab.example"
    echo "Units:     lab-144-a (9441, marked as lab), lab-144-b (9442), lab-143 (9443)"
    echo "Logs:      $LAB_DIR/log and $LAB_DIR/app/storage/logs"; } | tee "$LAB_DIR/ACCESS.txt" ;;
test)
  [ -f "$LAB_DIR/ACCESS.txt" ] || die "start the lab first"
  exec python3 "$ROOT/tests/lab/e2e.py" "http://127.0.0.1:$PORT" "$LAB_DIR" ;;
state)
  for p in $UNITS; do echo "== unit $p"; curl -ks "https://127.0.0.1:$p/lab/state" | python3 -m json.tool; done ;;
reset)
  for p in $UNITS; do curl -ks -X POST "https://127.0.0.1:$p/lab/reset" >/dev/null; done; echo "units reset" ;;
stop)
  [ -f "$LAB_DIR/.durg-lab" ] || die "no test lab in $LAB_DIR"
  stop; rm -rf "$LAB_DIR"; echo "stopped and deleted" ;;
*) sed -n '2,14p' "$0" | sed 's/^# \{0,1\}//'; exit 64 ;;
esac
