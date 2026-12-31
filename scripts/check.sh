#!/usr/bin/env bash
# DURG-CMS quality gate: runs every check and writes an audit report. This is the main gate; GitHub CI, when it is
# available, runs the same script.
#
#   bash scripts/check.sh                 on a machine with PHP 8.4.1+, composer, Node.js 22, shellcheck and gitleaks
#   bash scripts/check.sh --fetch-tools   also download the pinned shellcheck and gitleaks (Linux x86_64)
#   bash scripts/check.sh --docker        in a container with all tools; needs only Docker (--php 8.4 for another PHP)
#   options: --ignore-php   run on an older PHP; the report then says the PHP version was not checked
#            --report DIR   where to write the report (default: check-report/)
#            --label TEXT   name of this run in the report (default: the PHP version)
#
# Needs network access to the package registries. The checks work on a copy, so .env, vendor/ and node_modules/ in
# your checkout are neither used nor changed.
#
# Results: PASS, FAIL, or NOT RUN with the reason. A check that did not run is never shown as passed.
# Exit code: 0 all passed, 1 something failed, 2 nothing failed but something did not run.
#
# Existing findings are in quality/ (baselines); only new ones fail. Refresh one only after a review.
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
REPORT="$ROOT/check-report"; LABEL=""; DOCKER=0; PHPV=8.5; IGNORE_PHP=0; FETCH=0
usage() { sed -n '2,20p' "$0" | sed 's/^# \{0,1\}//'; }
while [ $# -gt 0 ]; do
  case "$1" in
    --docker) DOCKER=1 ;;
    --php) PHPV="${2:?--php needs a version}"; shift ;;
    --ignore-php) IGNORE_PHP=1 ;;
    --fetch-tools) FETCH=1 ;;
    --report) REPORT="${2:?--report needs a directory}"; shift ;;
    --label) LABEL="${2:?--label needs a text}"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) echo "unknown option $1"; usage; exit 64 ;;
  esac; shift
done
mkdir -p "$REPORT/logs" || exit 64
REPORT="$(cd "$REPORT" && pwd)"
rm -f "$REPORT"/results.tsv "$REPORT"/report.md "$REPORT"/logs/*.log

if [ "$DOCKER" = 1 ]; then
  command -v docker >/dev/null || { echo "docker is not installed"; exit 64; }
  IMG="durg-cms-checks:php$PHPV"
  docker build -q --build-arg PHP_VERSION="$PHPV" -t "$IMG" - < "$ROOT/docker/Dockerfile.checks" >/dev/null || { echo "cannot build $IMG"; exit 64; }
  exec docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp/home \
    -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0='*' \
    -v "$ROOT:/src:ro" -v "$REPORT:/report" "$IMG" bash /src/scripts/check.sh --report /report --label "${LABEL:-PHP $PHPV (Docker)}"
fi

for t in php git tar; do command -v "$t" >/dev/null || { echo "$t is required"; exit 64; }; done
git -C "$ROOT" rev-parse --is-inside-work-tree >/dev/null 2>&1 || { echo "$ROOT is not a git checkout"; exit 64; }
LABEL="${LABEL:-PHP $(php -r 'echo PHP_VERSION;')}"
LIB="$ROOT/scripts/check-lib.php"
RES="$REPORT/results.tsv"
W="$(mktemp -d)"
export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1

# ---- pinned tools
if [ "$FETCH" = 1 ]; then
  fetch() {   # name url sha256 path-in-archive
    curl -fsSL -o "$W/$1.a" "$2" && echo "$3  $W/$1.a" | sha256sum -c --quiet - \
      && tar -xf "$W/$1.a" -C "$W/tools/x" "$4" && mv "$W/tools/x/$4" "$W/tools/bin/$1" \
      || echo "could not fetch $1; its check will be NOT RUN unless it is installed"
  }
  mkdir -p "$W/tools/bin" "$W/tools/x"
  fetch gitleaks https://github.com/gitleaks/gitleaks/releases/download/v8.30.0/gitleaks_8.30.0_linux_x64.tar.gz \
    79a3ab579b53f71efd634f3aaf7e04a0fa0cf206b7ed434638d1547a2470a66e gitleaks
  fetch shellcheck https://github.com/koalaman/shellcheck/releases/download/v0.11.0/shellcheck-v0.11.0.linux.x86_64.tar.xz \
    8c3be12b05d5c177a04c29e3c78ce89ac86f1595681cab149b65b97c4e227198 shellcheck-v0.11.0/shellcheck
  export PATH="$W/tools/bin:$PATH"
fi

# ---- the list; every check starts as NOT RUN, so an interrupted run cannot look complete
CHECKS="php-version|Supported PHP version
composer-valid|composer.json and composer.lock agree
composer-install|PHP packages install from the lock file
npm-build|Node packages install and the frontend builds
php-syntax|PHP syntax
phpunit|PHPUnit test suite
phpstan|Static analysis (Larastan)
pint|Code style (Pint)
shell-syntax|Shell script syntax
shellcheck|Shell script analysis (ShellCheck)
secrets-files|Secrets in the files (Gitleaks)
secrets-history|Secrets in the git history (Gitleaks)
composer-audit|Known vulnerabilities in PHP packages
npm-audit|Known vulnerabilities in Node packages
licenses|Licences of all packages
security-layer|DURG security layer"
printf '%s\n' "$CHECKS" | while IFS='|' read -r id title; do printf '%s\t%s\tNOT RUN\t0\tthe run ended before this check\n' "$id" "$title"; done > "$RES"

finish() { rc=$?; trap - EXIT; rm -rf "$W"; echo; php "$LIB" report "$RES" "$LABEL" "$(git -C "$ROOT" describe --always --dirty 2>/dev/null)" "$REPORT/report.md"; rr=$?; [ "$rc" -gt 2 ] && exit "$rc"; exit "$rr"; }
trap finish EXIT
trap 'exit 130' INT TERM

DETAIL="$W/detail"
say() { printf '%s' "$*" > "$DETAIL"; }
skip() { say "$*"; return 3; }
ok() { [ "$(awk -F'\t' -v i="$1" '$1 == i { print $3 }' "$RES")" = PASS ]; }
check() {   # id function : 0 = PASS, 3 = NOT RUN, anything else = FAIL
  local id="$1" t0 rc st; t0=$(date +%s); : > "$DETAIL"
  ( cd "$C" && "$2" ) > "$REPORT/logs/$id.log" 2>&1; rc=$?
  case "$rc" in 0) st=PASS ;; 3) st="NOT RUN" ;; *) st=FAIL; [ -s "$DETAIL" ] || say "see logs/$id.log" ;; esac
  php "$LIB" set "$RES" "$id" "$st" "$(( $(date +%s) - t0 ))" "$(cat "$DETAIL")"
  printf '%-8s %s%s\n' "$st" "$(printf '%s\n' "$CHECKS" | sed -n "s/^$id|//p")" "$([ -s "$DETAIL" ] && printf ' - %s' "$(cat "$DETAIL")")"
}

# ---- a clean copy of the tracked and new files (nothing git ignores)
C="$W/copy"; mkdir "$C"
( cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' f; do [ -e "$f" ] && printf '%s\0' "$f"; done \
  | tar --null -T - -cf - ) | tar -xf - -C "$C" || { echo "cannot copy the checkout"; exit 64; }
cp "$C/.env.example" "$C/.env"
mkdir -p "$C"/storage/framework/{cache/data,sessions,views} "$C/storage/logs" "$C/bootstrap/cache"

PLAT=""; [ "$IGNORE_PHP" = 1 ] && PLAT="--ignore-platform-req=php"
c_php_version() {
  php -r 'exit(version_compare(PHP_VERSION, "8.4.1", ">=") ? 0 : 1);' && { say "$(php -r 'echo PHP_VERSION;')"; return 0; }
  [ "$IGNORE_PHP" = 1 ] && { skip "ran on $(php -r 'echo PHP_VERSION;') with --ignore-php; DURG-CMS needs 8.4.1 or later"; return 3; }
  say "$(php -r 'echo PHP_VERSION;'); DURG-CMS needs 8.4.1 or later"; return 1
}
c_composer_valid() { command -v composer >/dev/null || { skip "composer is not installed"; return 3; }; composer validate --strict; }
c_composer_install() {
  command -v composer >/dev/null || { skip "composer is not installed"; return 3; }
  # shellcheck disable=SC2086
  composer install --prefer-dist --no-progress $PLAT
}
c_npm_build() { command -v npm >/dev/null || { skip "npm is not installed"; return 3; }; npm ci --no-audit --no-fund && npm run build; }
c_php_syntax() {
  local n; n=$(find app bootstrap config database routes scripts security tests -name '*.php' ! -path 'bootstrap/cache/*' | wc -l | tr -d ' ')
  find app bootstrap config database routes scripts security tests -name '*.php' ! -path 'bootstrap/cache/*' -print0 | xargs -0 -n1 php -l && say "$n files"
}
c_phpunit() {
  ok composer-install || { skip "the PHP packages are not installed"; return 3; }
  ok npm-build || { skip "the frontend is not built"; return 3; }
  ./vendor/bin/phpunit --colors=never; local rc=$?
  say "$(grep -E '^(OK|Tests:)' "$REPORT/logs/phpunit.log" | tail -1)"; return $rc
}
c_phpstan() {
  ok composer-install || { skip "the PHP packages are not installed"; return 3; }
  # Larastan starts the application: an in-memory database and a throw-away key
  APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" \
    ./vendor/bin/phpstan analyse --memory-limit=2G --no-progress --no-ansi
}
c_pint() {
  ok composer-install || { skip "the PHP packages are not installed"; return 3; }
  ./vendor/bin/pint --test --format=json > "$W/pint.json"
  php "$LIB" pint "$W/pint.json" quality/pint-baseline.txt "$DETAIL"
}
scripts() { ls offline/*.sh scripts/*.sh docker/*.sh docker/nginx/*.sh sites/*.sh; }
c_shell_syntax() { local rc=0 f; for f in $(scripts); do bash -n "$f" || { echo "$f"; rc=1; }; done; return $rc; }
c_shellcheck() {
  command -v shellcheck >/dev/null || { skip "shellcheck is not installed"; return 3; }
  # shellcheck disable=SC2046
  shellcheck -S warning -f json $(scripts) > "$W/sc.json"
  php "$LIB" shellcheck "$W/sc.json" quality/shellcheck-baseline.txt "$DETAIL"
}
c_secrets_files() {
  command -v gitleaks >/dev/null || { skip "gitleaks is not installed"; return 3; }
  rm -rf "$W/scan"; mkdir "$W/scan"
  ( cd "$ROOT" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' f; do [ -e "$f" ] && printf '%s\0' "$f"; done | tar --null -T - -cf - ) | tar -xf - -C "$W/scan"
  cd "$W/scan" && gitleaks dir . --config .gitleaks.toml --no-banner --no-color --redact -v
}
c_secrets_history() {
  command -v gitleaks >/dev/null || { skip "gitleaks is not installed"; return 3; }
  [ "$(git -C "$ROOT" rev-parse --is-shallow-repository)" = false ] || { skip "this is a shallow clone; run git fetch --unshallow"; return 3; }
  cd "$ROOT" && gitleaks git . --config .gitleaks.toml --no-banner --no-color --redact -v
}
c_composer_audit() {
  command -v composer >/dev/null || { skip "composer is not installed"; return 3; }
  composer audit --locked --format=json --abandoned=report > "$W/ca.json"
  php "$LIB" composer-audit "$W/ca.json" "$DETAIL"
}
c_npm_audit() {
  command -v npm >/dev/null || { skip "npm is not installed"; return 3; }
  npm audit --json > "$W/na.json"
  php "$LIB" npm-audit "$W/na.json" "$DETAIL"
}
c_licenses() { php "$LIB" licenses composer.lock package-lock.json quality/licenses.json "$DETAIL"; }
c_security_layer() { command -v python3 >/dev/null || { skip "python3 is not installed"; return 3; }; bash scripts/durg-security.sh --dry-run; local rc=$?; say "$(grep 'to apply' "$REPORT/logs/security-layer.log" | tail -1)"; [ $rc = 0 ] && grep -q '^0 to apply' "$REPORT/logs/security-layer.log"; }

check php-version c_php_version
check composer-valid c_composer_valid
check licenses c_licenses
check security-layer c_security_layer
check shell-syntax c_shell_syntax
check shellcheck c_shellcheck
check php-syntax c_php_syntax
check secrets-files c_secrets_files
check secrets-history c_secrets_history
check composer-install c_composer_install
check npm-build c_npm_build
check phpunit c_phpunit
check phpstan c_phpstan
check pint c_pint
check composer-audit c_composer_audit
check npm-audit c_npm_audit
