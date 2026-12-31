#!/usr/bin/env bash
# ONLINE machine: builds everything an air-gapped DURG-CMS install needs into one file.
#   bash scripts/build-offline-bundle.sh <version> [amd64|arm64]
# Output: dist/durg-cms-offline-<version>-<arch>.tar  (+ .sha256)
# Offline mode: DURG_OFFLINE_STORE=<offline source store> (set by the store's build.sh)
# builds with docker/Dockerfile.offline and --network none from the stored packages and
# durg.local/* base images, takes MySQL/Redis/Caddy and the Docker binaries from the store,
# and never contacts the internet.
# Signing (DURG-FW IMAGE_SIGN=1): set DURG_BUNDLE_SIGN_KEY=/path/bundle.key (RSA or EC private
# key, kept offline) and the bundle's SHA256SUMS is signed; install.sh then verifies it and pins
# the public key, so later upgrades must come from the same key. Make a key once with:
#   openssl genpkey -algorithm EC -pkeyopt ec_paramgen_curve:P-384 -out bundle.key
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="${1:?usage: $0 <version> [amd64|arm64]}"
ARCH="${2:-amd64}"
DOCKER_VERSION="${DOCKER_VERSION:-27.5.1}"     # static Docker Engine for targets without Docker
COMPOSE_VERSION="${COMPOSE_VERSION:-2.32.4}"
case "$ARCH" in amd64) DARCH=x86_64 ;; arm64) DARCH=aarch64 ;; *) echo "arch must be amd64 or arm64"; exit 1 ;; esac

NAME="durg-cms-offline-${VERSION}-${ARCH}"
OUT="dist/${NAME}"
rm -rf "$OUT" && mkdir -p "$OUT"/{images,docker-engine}

echo "== 1/6 Pre-flight checks"
grep -rqE 'Admix ?Central' resources 2>/dev/null && echo "WARNING: 'AdmixCentral' text remains — run scripts/rebrand.sh --apply"
# Brand and DURG-FW patches are idempotent: apply them so the bundle never ships unpatched code.
bash scripts/apply-branding.sh --apply >/dev/null
# 2.8.0: durg-fw-compat.sh / durg-fw-look.sh are retired (the source is a DURG-FW-only fork of upstream)
if ! SEC="$(bash scripts/durg-security.sh --apply 2>&1)"; then
  echo "$SEC"; echo "ERROR: DURG-CMS security layer failed (FAIL lines above)"; exit 1
fi
echo "$SEC" | tail -1
bash scripts/durg-deps.sh --apply
grep -q "trustProxies(at: \['10.0.0.0/8'" bootstrap/app.php && sed -i "/trustProxies(at: \['10.0.0.0\/8'/d" bootstrap/app.php
if [ -n "${DURG_BUNDLE_SIGN_KEY:-}" ]; then
  [ -r "$DURG_BUNDLE_SIGN_KEY" ] || { echo "ERROR: cannot read DURG_BUNDLE_SIGN_KEY=$DURG_BUNDLE_SIGN_KEY"; exit 1; }
  openssl pkey -in "$DURG_BUNDLE_SIGN_KEY" -noout 2>/dev/null || { echo "ERROR: DURG_BUNDLE_SIGN_KEY is not a private key"; exit 1; }
else
  echo "NOTE: DURG_BUNDLE_SIGN_KEY not set - the bundle is checksummed but not signed"
fi
bash scripts/scan-external.sh --strict || { echo "Set ALLOW_EXTERNAL=1 to build anyway."; [ "${ALLOW_EXTERNAL:-0}" = 1 ] || exit 1; }

echo "== 2/6 Build DURG-CMS images (linux/${ARCH})"
# The Reverb key is public (browsers see it) and is compiled into the frontend,
# so it is fixed per release. The secret is generated on each target.
REVERB_APP_KEY="$(openssl rand -hex 16)"
BUILD_ENV="$(mktemp)"; trap 'rm -f "$BUILD_ENV"' EXIT
printf 'APP_NAME="DURG-CMS"\nREVERB_APP_KEY=%s\nDURG_TAG=%s\n' "$REVERB_APP_KEY" "$VERSION" > "$BUILD_ENV"
if [ -n "${DURG_OFFLINE_STORE:-}" ]; then
  [ -d "$DURG_OFFLINE_STORE/.work/deps/vendor" ] || { echo "ERROR: $DURG_OFFLINE_STORE/.work/deps not prepared (run the store's build.sh)"; exit 1; }
  for t in app web; do
    img="durg-cms"; [ "$t" = web ] && img="durg-cms-web"
    docker build --network none --pull=false --platform "linux/${ARCH}" \
      --build-context deps="$DURG_OFFLINE_STORE/.work/deps" -f docker/Dockerfile.offline --target "$t" \
      --build-arg VITE_APP_NAME="DURG-CMS" --build-arg VITE_REVERB_APP_KEY="$REVERB_APP_KEY" \
      --build-arg DURG_PHP_BASE="${DURG_PHP_BASE:-durg.local/php-base:8.5}" \
      -t "${img}:${VERSION}" .
  done
else
  # connected machine without a store: the same packages and base images as scripts/make-offline-source.sh, then the
  # same Dockerfile. The packages come from composer.lock and package-lock.json only.
  P="linux/${ARCH}"; NODE_IMAGE="${NODE_IMAGE:-node:22-alpine}"; NGINX_IMAGE="${NGINX_IMAGE:-nginx:1.27-alpine}"; PHP_SERIES="${PHP_SERIES:-8.5}"
  DEPS="$(mktemp -d)"; trap 'rm -f "$BUILD_ENV"; rm -rf "$DEPS"' EXIT
  docker run --rm -v "$PWD:/app:ro" composer:2 sh -c '
    mkdir /tmp/w && cd /tmp/w && cp /app/composer.json /app/composer.lock . &&
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs --no-interaction --quiet &&
    { composer audit --no-dev --locked --format=plain > AUDIT-php.txt 2>&1 || true; } && tar -cf - vendor AUDIT-php.txt' | tar -xf - -C "$DEPS"
  docker run --rm --platform "$P" -v "$PWD:/app:ro" "$NODE_IMAGE" sh -c '
    mkdir -p /tmp/w/browser && cd /tmp/w && cp /app/package.json /app/package-lock.json /app/.npmrc . &&
    npm ci --no-audit --no-fund --loglevel=error >&2 && { npm audit --omit=dev > AUDIT-npm.txt 2>&1 || true; } &&
    (cd browser && npm pack --silent sweetalert2@11 >/dev/null) && tar -cf - node_modules browser AUDIT-npm.txt' | tar -xf - -C "$DEPS"
  [ -d "$DEPS/vendor" ] && [ -d "$DEPS/node_modules" ] || { echo "ERROR: the PHP or npm packages could not be collected"; exit 1; }
  head -3 "$DEPS/AUDIT-php.txt"; tail -1 "$DEPS/AUDIT-npm.txt"
  docker build --pull --platform "$P" -f docker/Dockerfile.phpbase --build-arg PHP_VERSION="$PHP_SERIES" -t "durg.local/php-base:${PHP_SERIES}" .
  for i in "$NODE_IMAGE" "$NGINX_IMAGE"; do docker pull --platform "$P" "$i"; docker tag "$i" "durg.local/$i"; done
  for t in app web; do
    img="durg-cms"; [ "$t" = web ] && img="durg-cms-web"
    docker build --network none --pull=false --platform "$P" --build-context deps="$DEPS" -f docker/Dockerfile.offline --target "$t" \
      --build-arg VITE_APP_NAME="DURG-CMS" --build-arg VITE_REVERB_APP_KEY="$REVERB_APP_KEY" \
      --build-arg DURG_PHP_BASE="durg.local/php-base:${PHP_SERIES}" --build-arg DURG_NODE="durg.local/$NODE_IMAGE" --build-arg DURG_NGINX="durg.local/$NGINX_IMAGE" \
      -t "${img}:${VERSION}" .
  done
fi

echo "== 3/6 Third-party images ($( [ -n "${DURG_OFFLINE_STORE:-}" ] && echo "from the offline store" || echo pull))"
for img in mysql:8.4 redis:7-alpine caddy:2-alpine; do
  if [ -n "${DURG_OFFLINE_STORE:-}" ]; then
    docker image inspect "$img" >/dev/null 2>&1 || { echo "ERROR: $img not loaded (the store's build.sh loads images/runtime-images.tar)"; exit 1; }
  else docker pull --platform "linux/${ARCH}" "$img"; fi
done

echo "== 4/6 Save images"
docker save "durg-cms:${VERSION}" "durg-cms-web:${VERSION}" mysql:8.4 redis:7-alpine caddy:2-alpine \
  | gzip > "$OUT/images/durg-cms-images.tar.gz"

echo "== 5/6 Static Docker Engine + Compose ($( [ -n "${DURG_OFFLINE_STORE:-}" ] && echo "from the offline store" || echo "download ${DOCKER_VERSION} / ${COMPOSE_VERSION}"))"
if [ -n "${DURG_OFFLINE_STORE:-}" ]; then
  cp "$DURG_OFFLINE_STORE/docker-engine/docker.tgz" "$DURG_OFFLINE_STORE/docker-engine/docker-compose" "$OUT/docker-engine/"
else
curl -fsSL -o "$OUT/docker-engine/docker.tgz" \
  "https://download.docker.com/linux/static/stable/${DARCH}/docker-${DOCKER_VERSION}.tgz"
curl -fsSL -o "$OUT/docker-engine/docker-compose" \
  "https://github.com/docker/compose/releases/download/v${COMPOSE_VERSION}/docker-compose-linux-${DARCH}"
curl -fsSL -o /tmp/compose.sha256 \
  "https://github.com/docker/compose/releases/download/v${COMPOSE_VERSION}/docker-compose-linux-${DARCH}.sha256"
(cd "$OUT/docker-engine" && echo "$(cut -d' ' -f1 /tmp/compose.sha256)  docker-compose" | sha256sum -c -)
fi

echo "== 6/6 Assemble bundle"
cp offline/compose.yml offline/Caddyfile offline/install.sh offline/durgctl.sh offline/tls-cert.sh offline/README-OFFLINE.md "$OUT/"
cp scripts/durg-secctl.sh scripts/security-env.sh "$OUT/"
cp scripts/durg-intelpack.sh "$OUT/"
[ -f SECURITY-DURG.md ] && cp SECURITY-DURG.md "$OUT/"
cp NOTICE "$OUT/"; [ -f LICENSE ] && cp LICENSE "$OUT/"
mkdir -p "$OUT/sites" "$OUT/branding"
cp sites/site-check.sh sites/enroll-keygen.sh sites/sites.csv.example sites/privilege-probes.txt \
   sites/durg-cms-privileges.csv sites/durg-cms-privileges.md sites/README.md "$OUT/sites/"
cp branding/*.svg branding/BRAND.md "$OUT/branding/"
# Target .env template = Docker template + any extra upstream keys
cp .env.docker.example "$OUT/env.template"
if [ -f .env.example ]; then
  printf '\n# ---- From upstream .env.example ----\n' >> "$OUT/env.template"
  grep -E '^[A-Z0-9_]+=' .env.example | while IFS= read -r line; do
    k="${line%%=*}"; case "$k" in VITE_*) continue ;; esac
    grep -q "^${k}=" "$OUT/env.template" || echo "$line" >> "$OUT/env.template"
  done
fi
cat > "$OUT/release.env" <<REL
DURG_VERSION=${VERSION}
DURG_ARCH=${ARCH}
DURG_TAG=${VERSION}
REVERB_APP_KEY=${REVERB_APP_KEY}
BUILT_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)
REL
chmod +x "$OUT/install.sh" "$OUT/durgctl.sh"
(cd "$OUT" && find . -type f ! -name SHA256SUMS ! -name 'SHA256SUMS.sig' ! -name durg-bundle.pub -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS)
if [ -n "${DURG_BUNDLE_SIGN_KEY:-}" ]; then
  openssl pkey -in "$DURG_BUNDLE_SIGN_KEY" -pubout -out "$OUT/durg-bundle.pub"
  openssl dgst -sha256 -sign "$DURG_BUNDLE_SIGN_KEY" -out "$OUT/SHA256SUMS.sig" "$OUT/SHA256SUMS"
  openssl dgst -sha256 -verify "$OUT/durg-bundle.pub" -signature "$OUT/SHA256SUMS.sig" "$OUT/SHA256SUMS" >/dev/null
  echo "Signed. Bundle key fingerprint (give it to the air-gapped site by a second route):"
  openssl pkey -pubin -in "$OUT/durg-bundle.pub" -outform DER | sha256sum | cut -d' ' -f1
fi

tar -C dist -cf "dist/${NAME}.tar" "$NAME"
(cd dist && sha256sum "${NAME}.tar" > "${NAME}.tar.sha256")
echo
echo "Bundle: dist/${NAME}.tar ($(du -h "dist/${NAME}.tar" | cut -f1))"
echo "Verify on the other side with: sha256sum -c ${NAME}.tar.sha256"
