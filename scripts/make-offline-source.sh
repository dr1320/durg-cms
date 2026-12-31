#!/usr/bin/env bash
# CONNECTED machine, once per release: collects EVERYTHING a DURG-CMS build needs into
# an "offline source store", so later builds run on an air-gapped host with no network.
#
#   bash scripts/make-offline-source.sh <store-dir> [--repo URL|PATH] [--ref COMMIT]
#
# The store holds:
#   source/          this repository at HEAD (or --repo at --ref) as a git repository, with this
#                    kit copied in and every kit patch applied and committed (branch durg-cms)
#   deps/            vendor.tar.gz (composer, no dev), node_modules.tar.gz (npm, Alpine/musl),
#                    browser/*.tgz (SweetAlert2), AUDIT-php.txt, AUDIT-npm.txt
#   images/          build-images.tar.gz: durg.local/php-base (PHP + extensions + composer),
#                    durg.local/node, durg.local/nginx; runtime-images.tar.gz: mysql, redis, caddy
#   docker-engine/   static Docker Engine + Compose for air-gapped target hosts
#   build.sh         the offline build (images + deployable bundle), README-OFFLINE-BUILD.md
#   SHA256SUMS       for everything except source/ (which you may change and rebuild)
# Then copy the store (or the .tar this script writes next to it) to the build host.
set -euo pipefail
KIT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:?usage: make-offline-source.sh <store-dir> [--repo URL|PATH] [--ref COMMIT]}"; shift
REPO="https://github.com/a-d-m-x/admixcentral.git"; REF="c934fb3"
while [ $# -gt 0 ]; do
  case "$1" in --repo) REPO="${2:?}"; shift ;; --ref) REF="${2:?}"; shift ;; *) echo "unknown option $1"; exit 1 ;; esac; shift
done
DOCKER_VERSION="${DOCKER_VERSION:-27.5.1}"; COMPOSE_VERSION="${COMPOSE_VERSION:-2.32.4}"
NODE_IMAGE="${NODE_IMAGE:-node:22-alpine}"; NGINX_IMAGE="${NGINX_IMAGE:-nginx:1.27-alpine}"
PHP_SERIES="${PHP_SERIES:-8.5}"; PHP_MIN_VERSION="${PHP_MIN_VERSION:-8.5.12}"
KITVER="$(sed -n 's/^## \([0-9][0-9.]*\) .*/\1/p' "$KIT/CHANGELOG-DURG.md" | head -1)"   # 2.8.1: the online kit (durg-setup.sh) is retired
# 3.3: in a DURG-CMS repository the source is this repository (HEAD), not the project it started from
FORK=0; [ -f "$KIT/artisan" ] && [ "$REPO" = "https://github.com/a-d-m-x/admixcentral.git" ] && { FORK=1; REPO="$KIT"; REF="$(git -C "$KIT" rev-parse HEAD)"; }
say() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
for t in docker git python3 openssl curl tar gzip sha256sum; do command -v "$t" >/dev/null || { echo "$t is required"; exit 1; }; done
[ -e "$OUT" ] && [ -n "$(ls -A "$OUT" 2>/dev/null)" ] && { echo "$OUT exists and is not empty"; exit 1; }
mkdir -p "$OUT"/{deps/browser,images,docker-engine}
OUT="$(cd "$OUT" && pwd)"
STAGE="$(mktemp -d "$OUT/.stage-XXXX")"

say "1/7 Source: $REPO @ $REF"
git clone --quiet "$REPO" "$OUT/source"
git -C "$OUT/source" checkout --quiet -b durg-cms "$REF"
cd "$OUT/source"
# the kit files
for item in docker offline branding security deps SECURITY-DURG.md \
            .dockerignore .env.docker.example NOTICE CHANGELOG-DURG.md; do
  [ -e "$KIT/$item" ] && { rm -rf "./$item"; cp -a "$KIT/$item" ./; }
done
mkdir -p scripts sites; cp -a "$KIT/scripts/." scripts/
for f in README.md site-check.sh enroll-keygen.sh sites.csv.example \
         privilege-probes.txt durg-cms-privileges.csv durg-cms-privileges.md; do cp -a "$KIT/sites/$f" sites/; done

say "2/7 Kit patches (branding, DURG-FW compatibility, look, security, dependency updates)"
[ "$FORK" = 1 ] || bash scripts/rebrand.sh --apply >/dev/null
bash scripts/apply-branding.sh --apply >/dev/null
# 2.8.0: only the security layer; durg-fw-compat/look are retired (DURG-FW-only fork). A new store starts
# from the previous store's source/ (git), not from upstream.
bash scripts/durg-security.sh --apply | tail -1
bash scripts/durg-deps.sh --apply
grep -q "trustProxies(at: \['10.0.0.0/8'" bootstrap/app.php && sed -i "/trustProxies(at: \['10.0.0.0\/8'/d" bootstrap/app.php
git add -A
git -c user.name="DURG-CMS kit" -c user.email="durg-cms-kit@localhost" commit --quiet --allow-empty \
  -m "DURG-CMS kit ${KITVER}: branding, DURG-FW compatibility and look, security layer, dependency updates"
git log --oneline -1

say "3/7 PHP packages (composer, no dev) and the security audit"
docker run --rm -v "$OUT/source:/app:ro" -v "$STAGE:/out" -w /tmp composer:2 sh -c '
  cp /app/composer.json /app/composer.lock . &&
  composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs --no-interaction --quiet &&
  { composer audit --no-dev --locked --format=plain > /out/AUDIT-php.txt 2>&1 || true; } &&
  tar -czf /out/vendor.tar.gz vendor'
cp "$STAGE/vendor.tar.gz" "$STAGE/AUDIT-php.txt" "$OUT/deps/"
head -3 "$OUT/deps/AUDIT-php.txt"

say "4/7 npm packages (Alpine/musl, for the Vite build) and browser libraries"
docker run --rm -v "$OUT/source:/app:ro" -v "$STAGE:/out" -w /tmp "$NODE_IMAGE" sh -c '
  cp /app/package.json /app/package-lock.json /app/.npmrc . &&
  npm ci --no-audit --no-fund --loglevel=error &&
  { npm audit --omit=dev > /out/AUDIT-npm.txt 2>&1 || true; } &&
  tar -czf /out/node_modules.tar.gz node_modules &&
  mkdir -p /out/browser && cd /out/browser && npm pack --silent sweetalert2@11 >/dev/null'
cp "$STAGE/node_modules.tar.gz" "$STAGE/AUDIT-npm.txt" "$OUT/deps/"; cp "$STAGE"/browser/*.tgz "$OUT/deps/browser/"
tail -1 "$OUT/deps/AUDIT-npm.txt"

say "5/7 Base images (stored under durg.local/ names no registry serves)"
docker build --pull -q -f docker/Dockerfile.phpbase --build-arg PHP_VERSION="$PHP_SERIES" -t durg.local/php-base:build . >/dev/null
PHPV="$(docker run --rm --entrypoint php durg.local/php-base:build -r 'echo PHP_VERSION;')"
docker run --rm --entrypoint php durg.local/php-base:build -r "exit(version_compare(PHP_VERSION, '$PHP_MIN_VERSION', '>=') ? 0 : 1);" \
  || { echo "PHP $PHPV is older than PHP_MIN_VERSION=$PHP_MIN_VERSION"; exit 1; }
docker tag durg.local/php-base:build "durg.local/php-base:$PHPV"; docker tag durg.local/php-base:build "durg.local/php-base:$PHP_SERIES"
docker pull -q "$NODE_IMAGE" >/dev/null; docker pull -q "$NGINX_IMAGE" >/dev/null
docker tag "$NODE_IMAGE" "durg.local/${NODE_IMAGE}"; docker tag "$NGINX_IMAGE" "durg.local/${NGINX_IMAGE}"
for img in mysql:8.4 redis:7-alpine caddy:2-alpine; do docker pull -q "$img" >/dev/null; done
docker save "durg.local/php-base:$PHPV" "durg.local/php-base:$PHP_SERIES" "durg.local/${NODE_IMAGE}" "durg.local/${NGINX_IMAGE}" \
  | gzip > "$OUT/images/build-images.tar.gz"
docker save mysql:8.4 redis:7-alpine caddy:2-alpine | gzip > "$OUT/images/runtime-images.tar.gz"
docker image rm durg.local/php-base:build >/dev/null
echo "  PHP $PHPV, $(docker run --rm "durg.local/${NODE_IMAGE}" node --version 2>/dev/null) , $NGINX_IMAGE, mysql:8.4, redis:7-alpine, caddy:2-alpine"

say "6/7 Static Docker Engine ${DOCKER_VERSION} + Compose ${COMPOSE_VERSION} (for air-gapped target hosts)"
curl -fsSL -o "$OUT/docker-engine/docker.tgz" "https://download.docker.com/linux/static/stable/x86_64/docker-${DOCKER_VERSION}.tgz"
curl -fsSL -o "$OUT/docker-engine/docker-compose" "https://github.com/docker/compose/releases/download/v${COMPOSE_VERSION}/docker-compose-linux-x86_64"
curl -fsSL -o "$STAGE/compose.sha256" "https://github.com/docker/compose/releases/download/v${COMPOSE_VERSION}/docker-compose-linux-x86_64.sha256"
(cd "$OUT/docker-engine" && echo "$(cut -d' ' -f1 "$STAGE/compose.sha256")  docker-compose" | sha256sum -c --quiet -)

say "7/7 Build script, manifest, checksums"
install -m 0755 "$KIT/scripts/offline-store-build.sh" "$OUT/build.sh"
install -m 0644 "$KIT/offline/README-OFFLINE-BUILD.md" "$OUT/README-OFFLINE-BUILD.md"
cat > "$OUT/MANIFEST.txt" <<EOF
DURG-CMS offline source store
created:       $(date -u +%Y-%m-%dT%H:%M:%SZ)
kit:           ${KITVER}
upstream:      ${REPO} @ ${REF}
source branch: durg-cms @ $(git -C "$OUT/source" rev-parse --short HEAD)
PHP:           ${PHPV} (durg.local/php-base:${PHP_SERIES}; floor ${PHP_MIN_VERSION})
node / nginx:  ${NODE_IMAGE} / ${NGINX_IMAGE} (as durg.local/...)
runtime:       mysql:8.4 redis:7-alpine caddy:2-alpine
docker engine: ${DOCKER_VERSION}, compose ${COMPOSE_VERSION}
composer audit: $(head -1 "$OUT/deps/AUDIT-php.txt")
npm audit:      $(tail -1 "$OUT/deps/AUDIT-npm.txt")
EOF
case "$STAGE" in "$OUT"/.stage-*) rm -rf -- "$STAGE" ;; esac
(cd "$OUT" && find . -path ./source -prune -o -path ./.work -prune -o -path ./dist -prune -o -type f ! -name SHA256SUMS -print0 \
  | sort -z | xargs -0 sha256sum > SHA256SUMS)
NAME="$(basename "$OUT")"
tar -C "$(dirname "$OUT")" -cf "$OUT.tar" "$NAME" && (cd "$(dirname "$OUT")" && sha256sum "$NAME.tar" > "$NAME.tar.sha256")
cat "$OUT/MANIFEST.txt"
echo
echo "Store: $OUT  ($(du -sh "$OUT" | cut -f1))"
echo "Copy:  $OUT.tar (+ .sha256) to the air-gapped build host, then: tar -xf $NAME.tar && cd $NAME && bash build.sh <version>"
