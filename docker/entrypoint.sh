#!/bin/sh
# DURG-CMS container entrypoint. First argument selects the role:
#   app | worker | reverb | scheduler | <any command, e.g. php artisan about>
set -e
cd /var/www/html
role="${1:-app}"

if [ ! -f .env ]; then
  echo "[durg] /var/www/html/.env is missing. Create it with scripts/init-env.sh" >&2
  exit 1
fi
if ! grep -q '^APP_KEY=base64:' .env; then
  echo "[durg] APP_KEY is not set in .env. Run scripts/init-env.sh" >&2
  exit 1
fi

mkdir -p storage/app/public storage/framework/cache storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache

php artisan package:discover --ansi >/dev/null

case "$role" in
  app|worker|reverb|scheduler) ;;
  *) exec "$@" ;;   # one-off commands (tinker, migrate...) run uncached
esac

# Database schema: created on the first start, upgraded on later ones
# (idempotent). The administrator is created in the browser at /setup;
# upstream's interactive "php artisan install" is not used in containers.
if [ "$role" = "app" ]; then
  tries=0
  until php artisan migrate --force --no-interaction; do
    tries=$((tries + 1))
    [ "$tries" -ge 20 ] && { echo "[durg] migrations failed" >&2; exit 1; }
    echo "[durg] database not ready, retrying ($tries/20)..."
    sleep 3
  done
fi

php artisan optimize:clear >/dev/null
php artisan config:cache
php artisan route:cache || echo "[durg] route:cache skipped"
php artisan view:cache
php artisan event:cache || true

# DURG-CMS 3.3: encrypts the configuration backups that 3.2 and older kept unencrypted
if [ "$role" = "app" ]; then
  php artisan durg:config-history || echo "[durg] old configuration backups not converted; tried again tonight"
fi

# Docker Desktop for Linux maps container root to the desktop user, so the
# stack runs as root there. FPM then needs -R.
if [ "$(id -u)" = 0 ] && [ "$role" = app ]; then
  printf '[www]\nuser = root\ngroup = root\n' > /usr/local/etc/php-fpm.d/zzz-durg-root.conf
  exec php-fpm -F -R
fi

case "$role" in
  app)       exec php-fpm -F ;;
  worker)    exec php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600 ;;
  reverb)    exec php artisan reverb:start --host=0.0.0.0 --port=8080 ;;
  scheduler) exec php artisan schedule:work ;;
esac
