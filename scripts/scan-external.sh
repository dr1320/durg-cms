#!/usr/bin/env bash
# Lists things the PAGES load from the internet by themselves (scripts, styles,
# fonts, images, map tiles). On an air-gapped network each one fails, so the
# kit serves them locally (the DURG-CMS views + the image build).
# Ordinary links a user clicks (<a href="https://...">) are not loads and are
# not reported.
#   bash scripts/scan-external.sh [--strict]   (--strict exits 1 if any load is found)
set -euo pipefail
cd "$(dirname "$0")/.."

IGNORE='(w3\.org|xmlns|localhost|127\.0\.0\.1|example\.(com|org)|schemas?\.)'
SRC=(resources/views resources/js resources/css)

echo "== Loaded by the browser from the internet =="
LOADS=$(
  {
    # <script src>, <img src>, <iframe src>, <source src>
    grep -rhoE "<(script|img|iframe|source|audio|video|embed)[^>]*src=[\"']https?://[^\"']+" "${SRC[@]}" 2>/dev/null
    # <link ... href> (stylesheets, fonts, preconnect, icons, manifests)
    grep -rhoE "<link[^>]*href=[\"']https?://[^\"']+" "${SRC[@]}" 2>/dev/null
    # CSS: @import url / url()
    grep -rhoE "@import[^;]*https?://[^)\"';]+|url\([\"']?https?://[^)\"']+" "${SRC[@]}" 2>/dev/null
    # JavaScript: element.src/href assignments, fetch/import of absolute URLs, map tile layers
    grep -rhoE "\.(src|href)[[:space:]]*=[[:space:]]*[\"'\`]https?://[^\"'\`]+|(fetch|import)\([\"'\`]https?://[^\"'\`]+|tileLayer\([\"'\`]https?://[^\"'\`]+" "${SRC[@]}" 2>/dev/null
  } | grep -vE "$IGNORE" | sed -E 's/^.*(https?:\/\/)/\1/' | sort -u || true
)
if [ -n "$LOADS" ]; then echo "$LOADS"; else echo "(none)"; fi

echo
echo "== Hosts the server code contacts (review; blocked offline by the air-gap compose) =="
grep -rhoE "https?://[a-zA-Z0-9.-]+\.[a-z]{2,}" app config routes 2>/dev/null \
  | grep -vE "$IGNORE" | sed -E 's#^https?://##' | sort | uniq -c | sort -rn | head -15 || true

if [ "${1:-}" = "--strict" ] && [ -n "$LOADS" ]; then
  echo; echo "Pages still load the items above from the internet — serve them locally before an air-gapped build."
  exit 1
fi
