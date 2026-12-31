#!/usr/bin/env bash
# DURG-CMS dependency update: replaces upstream's composer.lock with the kit's
# (deps/composer.lock), which updates the PHP packages with published security
# advisories (Laravel 12.73, Fortify 1.43, Symfony 7.4.23 / 8.1.11, league/commonmark
# 2.10.7, phpseclib 3.0.59, ...; "composer audit": no advisories on 2026-11-24).
# Applied only over the exact upstream lock it was made from (AdmixCentral c934fb3), so a
# newer upstream is never silently downgraded. The counterpart of DURG-FW's package
# refresh before a release (VULN_REPORT / PHP_MIN_VERSION).
#   bash scripts/durg-deps.sh           # dry run
#   bash scripts/durg-deps.sh --apply
set -euo pipefail
cd "$(dirname "$0")/.."
UPSTREAM_SHA=71d633ed2236f04767dda3faad27fd9996091b40e9c4c7c09a2a8c0732d99c8b
KIT=deps/composer.lock
cur="$(sha256sum composer.lock | cut -d' ' -f1)"
if [ ! -f "$KIT" ]; then
  # a checkout of the DURG-CMS repository: its own composer.lock is the maintained one (there is no deps/ directory)
  [ "$cur" = "$UPSTREAM_SHA" ] && { echo "  FAIL  $KIT missing and composer.lock is the unpatched upstream one"; exit 1; }
  echo "  done  composer.lock: maintained in this repository"; exit 0
fi
want="$(sha256sum "$KIT" | cut -d' ' -f1)"
if [ "$cur" = "$want" ]; then echo "  done  composer.lock: DURG-CMS security update"; exit 0; fi
if [ "$cur" != "$UPSTREAM_SHA" ]; then
  echo "  WARN  composer.lock differs from AdmixCentral c934fb3: kit update not applied."
  echo "        Check it yourself: composer audit --locked"
  exit 0
fi
if [ "${1:-}" = --apply ]; then cp "$KIT" composer.lock; echo "  edit  composer.lock: DURG-CMS security update applied"
else echo "  edit  composer.lock: DURG-CMS security update (dry run - re-run with --apply)"; fi
