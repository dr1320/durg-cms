#!/usr/bin/env bash
# Rebrands user-visible "AdmixCentral" text to DURG-CMS.
# Only display strings are changed; lowercase identifiers (admixcentral paths,
# script names, DB names, namespaces) are left alone so nothing breaks.
#
#   scripts/rebrand.sh           # dry run: show what would change
#   scripts/rebrand.sh --apply   # write changes (commit first!)
set -euo pipefail
cd "$(dirname "$0")/.."

NEW_NAME="${NEW_NAME:-DURG-CMS}"
APPLY=false; [ "${1:-}" = "--apply" ] && APPLY=true

TARGETS=()
for p in resources lang app routes config/app.php public/manifest.json public/manifest.webmanifest \
         public/site.webmanifest public/offline.html README.md; do
  [ -e "$p" ] && TARGETS+=("$p")
done

mapfile -t FILES < <(grep -rlE 'Admix ?Central' "${TARGETS[@]}" \
  --exclude-dir=node_modules --exclude-dir=vendor --exclude-dir=build 2>/dev/null || true)

if [ "${#FILES[@]}" -eq 0 ]; then
  echo "No display-branding strings found."
else
  echo "Files containing 'AdmixCentral' / 'Admix Central':"
  for f in "${FILES[@]}"; do
    echo "  $f ($(grep -cE 'Admix ?Central' "$f") lines)"
  done
  if $APPLY; then
    for f in "${FILES[@]}"; do
      sed -i.bak -E "s/Admix ?Central/${NEW_NAME}/g" "$f" && rm -f "$f.bak"
    done
    echo "Replaced with '${NEW_NAME}'."
  else
    echo "(dry run — re-run with --apply to change them)"
  fi
fi

echo
echo "Review manually (not auto-changed):"
echo "  Lowercase identifiers: $(grep -rl 'admixcentral' app config resources routes scripts 2>/dev/null | wc -l) files"
echo "  Platform badges / labels:  grep -rn 'PFSENSE\\|pfSense' resources/views | less"
echo "  Logo & favicon: upload in the app's Settings > Customization, or replace files in public/"
