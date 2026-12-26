#!/usr/bin/env bash
# DURG-CMS OFFLINE BUILD (air-gapped build host). Copied into the offline source store
# as build.sh by scripts/make-offline-source.sh. Needs: Docker Engine with BuildKit,
# bash, python3, openssl, tar, gzip, sha256sum. Never contacts the internet.
#
#   bash build.sh <version> [--images-only] [--keep-work]
#
#   1. verifies the store (SHA256SUMS; source/ is excluded, you may change it)
#   2. loads the stored base and runtime images if they are not loaded yet
#   3. unpacks the stored PHP and npm packages into .work/deps
#   4. re-applies the kit patches to source/ (idempotent; reports anything unexpected)
#   5. builds durg-cms:<version> and durg-cms-web:<version> with --network none from
#      docker/Dockerfile.offline, then (unless --images-only) the deployable air-gapped
#      bundle dist/durg-cms-offline-<version>-amd64.tar (install.sh, durgctl, images, Docker)
# Set DURG_BUNDLE_SIGN_KEY=/path/bundle.key to sign the bundle (see SECURITY-DURG.md).
set -euo pipefail
STORE="$(cd "$(dirname "$0")" && pwd)"; cd "$STORE"
VERSION="${1:?usage: bash build.sh <version> [--images-only] [--keep-work]}"; shift
IMAGES_ONLY=0 KEEP=0
for a in "$@"; do case "$a" in --images-only) IMAGES_ONLY=1 ;; --keep-work) KEEP=1 ;; *) echo "unknown option $a"; exit 1 ;; esac; done
[[ "$VERSION" =~ ^[A-Za-z0-9][A-Za-z0-9._-]{0,40}$ ]] || { echo "version: letters, digits, . _ - only"; exit 1; }
say() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
die() { printf '\nERROR: %s\n' "$*" >&2; exit 1; }
for t in docker python3 openssl tar gzip sha256sum; do command -v "$t" >/dev/null || die "$t is required"; done
docker info >/dev/null 2>&1 || die "Docker Engine is not reachable (is it running? are you in the docker group?)"

say "1/5 Verify the store"
sha256sum --quiet -c SHA256SUMS || die "checksum mismatch: the store is incomplete or was altered"
cat MANIFEST.txt
git -C source log --oneline -1 2>/dev/null || true
[ -n "$(git -C source status --porcelain 2>/dev/null)" ] && echo "  note: source/ has uncommitted changes; they are built as they are"

say "2/5 Load images"
need=0
for img in durg.local/php-base:8.5 durg.local/node:22-alpine durg.local/nginx:1.27-alpine; do
  docker image inspect "$img" >/dev/null 2>&1 || need=1; done
[ "$need" = 1 ] && { gunzip -c images/build-images.tar.gz | docker load; } || echo "  build images already loaded"
need=0
for img in mysql:8.4 redis:7-alpine caddy:2-alpine; do docker image inspect "$img" >/dev/null 2>&1 || need=1; done
[ "$need" = 1 ] && { gunzip -c images/runtime-images.tar.gz | docker load; } || echo "  runtime images already loaded"

say "3/5 Unpack stored packages"
W="$STORE/.work/deps"
if [ ! -f "$W/.done" ] || [ deps/vendor.tar.gz -nt "$W/.done" ] || [ deps/node_modules.tar.gz -nt "$W/.done" ]; then
  [ -d "$STORE/.work" ] && find "$STORE/.work" -mindepth 1 -delete
  mkdir -p "$W/browser"
  tar -xzf deps/vendor.tar.gz -C "$W"; tar -xzf deps/node_modules.tar.gz -C "$W"
  cp deps/browser/*.tgz "$W/browser/"; cp deps/AUDIT-php.txt deps/AUDIT-npm.txt "$W/"
  touch "$W/.done"
fi
rm -f "$W/browser/"leaflet*.tgz   # 2.6.5: no map, the map library is not built in
echo "  vendor: $(ls "$W/vendor" | wc -l) vendors, node_modules: $(ls "$W/node_modules" | wc -l) packages"

say "4/5 Kit patches: check only (2.7.0) - the committed source must already contain every patch"
cd "$STORE/source"
# The patches are committed in source/ (git log). Re-applying them at build time could silently change
# what is built (2.6.5: an overlay copy re-added removed code), so the build only checks and stops on drift.
# 2.8.0: durg-fw-compat.sh and durg-fw-look.sh patched the upstream source; after the DURG-FW-only rewrite
# (pfSense code removed, DurgFw names) the source is a fork and they no longer apply; removed in 2.8.1 (git history).
for s in durg-security; do
  out="$(bash "scripts/$s.sh" 2>&1)"; sum="$(printf '%s\n' "$out" | grep -E 'to apply, ' | tail -1)"
  echo "  $s: $sum"
  case "$sum" in "0 to apply, "*", 0 warnings, 0 critical failures") ;;
    *) printf '%s\n' "$out" | grep -E 'WARN|FAIL|apply  ' | head -20
       die "$s: source/ differs from the kit patches - commit the change in source/ (or fix the patch) first" ;; esac
done
( cd branding/public && find . -type f ) | while read -r f; do
  cmp -s "branding/public/$f" "public/$f" || die "branding: public/${f#./} differs from branding/public (bash scripts/apply-branding.sh --apply, then commit)"
done
cmp -s branding/durg-theme.css resources/css/durg-theme.css || die "branding: resources/css/durg-theme.css differs from branding/"
bash scripts/durg-deps.sh --apply
[ -n "$(git status --porcelain composer.lock 2>/dev/null)" ] && echo "  note: composer.lock changed: the stored vendor/ must match it (new packages need a new store)"

say "5/5 Build (no network)"
if [ "$IMAGES_ONLY" = 1 ]; then
  for t in app web; do
    img="durg-cms"; [ "$t" = web ] && img="durg-cms-web"
    docker build --network none --pull=false --build-context deps="$W" -f docker/Dockerfile.offline --target "$t" \
      --build-arg VITE_REVERB_APP_KEY="${REVERB_APP_KEY:-$(openssl rand -hex 16)}" -t "$img:$VERSION" .
  done
  echo "Images: durg-cms:$VERSION durg-cms-web:$VERSION"
else
  DURG_OFFLINE_STORE="$STORE" bash scripts/build-offline-bundle.sh "$VERSION" amd64
  mkdir -p "$STORE/dist"; mv -f "dist/durg-cms-offline-${VERSION}-amd64.tar" "dist/durg-cms-offline-${VERSION}-amd64.tar.sha256" "$STORE/dist/"
  echo "Bundle: $STORE/dist/durg-cms-offline-${VERSION}-amd64.tar  (install on the target: README-OFFLINE.md inside)"
fi
[ "$KEEP" = 1 ] || { cd "$STORE"; find "$STORE/.work" -mindepth 1 -delete; rmdir "$STORE/.work"; }
