#!/usr/bin/env bash
# Applies the DURG-CMS brand pack (branding/) to the source. Matches the
# DURG-FW kit .45 GUI: palette, Inter font, orange accent line, shield mark.
#   bash scripts/apply-branding.sh           # dry run
#   bash scripts/apply-branding.sh --apply   # make the changes (idempotent; commit first)
# Upstream-specific edits (manifest, CDN fonts, platform icons) are in
# the DURG-CMS views.
set -euo pipefail
cd "$(dirname "$0")/.."
APPLY=false; [ "${1:-}" = "--apply" ] && APPLY=true
say() { printf '  %s\n' "$*"; }
act() { if $APPLY; then "$@"; fi; }

echo "1. Logos, icons, fonts -> public/"
n=0
while IFS= read -r f; do
  n=$((n + 1)); act install -D -m 0644 "branding/public/$f" "public/$f"
done < <(cd branding/public && find . -type f | sed 's#^\./##' | sort)
say "$n files (favicon, app icons, logos, DURG-FW platform icon, Inter fonts + licence)"

echo "2. Theme colours and font (tailwind.config.js)"
TW=tailwind.config.js
act install -m 0644 branding/tailwind.durg.js tailwind.durg.js
if [ ! -f "$TW" ]; then say "(no $TW — skipped)"
elif grep -q 'durgBrand' "$TW"; then say "already themed"
elif grep -q '^export default {' "$TW"; then
  say "indigo -> DURG blue scale, sans -> Inter (original kept as $TW.orig)"
  if $APPLY; then
    [ -f "$TW.orig" ] || cp "$TW" "$TW.orig"
    sed -i 's/^export default {/const __durgBase = {/' "$TW"
    printf "\nimport durgBrand from './tailwind.durg.js';\nexport default durgBrand(__durgBase);\n" >> "$TW"
  fi
else
  echo "  ERROR: $TW does not start its config with 'export default {' — add durgBrand() by hand (branding/BRAND.md)"; exit 1
fi

echo "3. Theme overlay (resources/css/durg-theme.css)"
CSS=resources/css/app.css
act install -m 0644 branding/durg-theme.css resources/css/durg-theme.css
if grep -q "durg-theme.css" "$CSS"; then say "already imported"
else
  say "imported first in $CSS: Inter @font-face + orange accent line"
  act sed -i "1i @import './durg-theme.css';" "$CSS"
fi

echo "4. Application logo component"
LOGO=resources/views/components/application-logo.blade.php
if [ ! -f "$LOGO" ]; then say "(not present)"
elif grep -q 'aria-label="DURG-CMS"' "$LOGO"; then say "already the DURG-CMS shield"
else
  say "$LOGO -> DURG-CMS shield (original kept as .orig)"
  if $APPLY; then
    [ -f "$LOGO.orig" ] || cp "$LOGO" "$LOGO.orig"
    sed '1s|<svg |<svg {{ $attributes }} |' branding/mark.svg > "$LOGO"
  fi
fi

if ! $APPLY; then echo; echo "(dry run — re-run with --apply)"; fi
exit 0
