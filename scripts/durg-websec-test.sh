#!/usr/bin/env bash
# durg-websec-test.sh - black-box test of the DURG-CMS web hardening (kit 2.4), the
# counterpart of DURG-FW's durg-websec-test.sh. Run from a test host (or the DURG-CMS
# host) with curl and openssl. Sends only harmless requests and uses no credentials.
#
#   bash scripts/durg-websec-test.sh [-b] [-m MB] [-H http://host:port] https://cms.example
#     -b      also test the sign-in lockout: sends wrong sign-ins until THIS test host is
#             locked out (release it on the DURG-CMS host: durgctl unlock <address>)
#     -m MB   configured DURG_MAX_UPLOAD_MB (default 25)
#     -H URL  the plain-HTTP address too (redirect test; default http://<same host>)
set -uo pipefail
BURST=0 MB=25 HURL=""
while getopts "bm:H:" o; do case "$o" in b) BURST=1 ;; m) MB="$OPTARG" ;; H) HURL="$OPTARG" ;; *) exit 2 ;; esac; done
shift $((OPTIND - 1))
URL="${1:?usage: durg-websec-test.sh [-b] [-m MB] [-H http-url] https://host[:port]}"; URL="${URL%/}"
HOSTPORT="${URL#*://}"; HOSTPORT="${HOSTPORT%%/*}"; HOST="${HOSTPORT%:*}"
[ -n "$HURL" ] || HURL="http://$HOST"
P=0 F=0 W=0
ok() { printf '  PASS  %s\n' "$*"; P=$((P + 1)); }
no() { printf '  FAIL  %s\n' "$*"; F=$((F + 1)); }
wn() { printf '  WARN  %s\n' "$*"; W=$((W + 1)); }
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
C=(curl -sk --max-time 20)

echo "== Headers ($URL/login)"
"${C[@]}" -D "$T/h" -o "$T/b" "$URL/login"; tr -d '\r' < "$T/h" > "$T/hh"
for x in Content-Security-Policy X-Frame-Options X-Content-Type-Options Referrer-Policy Permissions-Policy Cross-Origin-Opener-Policy; do
  grep -qi "^$x:" "$T/hh" && ok "$x" || no "$x missing"; done
grep -qi "^content-security-policy:.*frame-ancestors 'self'" "$T/hh" && ok "CSP frame-ancestors 'self'" || no "CSP without frame-ancestors"
grep -qi "^content-security-policy:.*object-src 'none'" "$T/hh" && ok "CSP object-src 'none'" || no "CSP without object-src 'none'"
grep -qiE '^server: .*[0-9]' "$T/hh" && no "Server header shows a version: $(grep -i '^server:' "$T/hh")" || ok "no server version"
grep -qi '^x-powered-by' "$T/hh" && no "X-Powered-By present" || ok "no X-Powered-By"
grep -i '^set-cookie:' "$T/hh" | grep -qi 'httponly' && ok "session cookie HttpOnly" || no "session cookie without HttpOnly"
if [[ "$URL" == https://* ]]; then
  grep -i '^set-cookie:' "$T/hh" | grep -qi 'secure' && ok "session cookie Secure" || no "session cookie without Secure"
fi
grep -i '^set-cookie:' "$T/hh" | grep -qi 'samesite=strict' && ok "session cookie SameSite=Strict" || wn "session cookie not SameSite=Strict"

echo "== Sign-in page"
grep -q 'durg/captcha' "$T/b" && ok "CAPTCHA on the sign-in page" || no "no CAPTCHA on the sign-in page"
grep -q 'login/magic' "$T/b" && no "e-mailed sign-in link offered" || ok "no e-mailed sign-in link"
"${C[@]}" -b "$T/j" -c "$T/j" -D "$T/ch" -o "$T/cap.svg" "$URL/durg/captcha"
grep -qi '^content-type: image/svg+xml' <(tr -d '\r' < "$T/ch") && ok "CAPTCHA image served" || no "CAPTCHA image not served"
grep -q '<text' "$T/cap.svg" && no "CAPTCHA answer readable as text in the SVG" || ok "CAPTCHA answer not present as text"

echo "== CAPTCHA is checked before the password"
"${C[@]}" -c "$T/j" -b "$T/j" -o "$T/l" "$URL/login"
tok="$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' "$T/l" | head -1)"
"${C[@]}" -c "$T/j" -b "$T/j" -o /dev/null "$URL/durg/captcha"
code="$("${C[@]}" -c "$T/j" -b "$T/j" -o /dev/null -w '%{http_code}' -X POST \
  --data-urlencode "_token=$tok" --data-urlencode "email=websec-test@invalid.example" \
  --data-urlencode "password=not-a-password" --data-urlencode "durg_captcha=WRONG1" "$URL/login")"
"${C[@]}" -c "$T/j" -b "$T/j" -o "$T/l2" "$URL/login"
if grep -q 'security check was not answered correctly' "$T/l2"; then ok "wrong CAPTCHA refused before the password (HTTP $code)"
else wn "wrong CAPTCHA: answer not recognised (HTTP $code) - check by hand"; fi

echo "== Request limits and routing"
big="$(head -c $(( (MB + 1) * 1048576 )) /dev/zero | "${C[@]}" -o /dev/null -w '%{http_code}' -X POST --data-binary @- "$URL/login")"
[ "$big" = 413 ] && ok "body over ${MB} MB refused (413)" || no "body over ${MB} MB answered HTTP $big"
for p in /info.php /phpinfo.php /storage/x.php /index.php/../.env /.env /.git/config /composer.json /vendor/autoload.php; do
  c="$("${C[@]}" -o /dev/null -w '%{http_code}' "$URL$p")"
  case "$c" in 403|404) ok "$p: $c" ;; *) no "$p answered HTTP $c" ;; esac; done
c="$("${C[@]}" -o /dev/null -w '%{http_code}' -X TRACE "$URL/")"; [ "$c" = 405 ] && ok "TRACE refused (405)" || wn "TRACE answered HTTP $c"
for p in /system/check-hostname /system/proxy-check /ws/device/auth /login/magic; do
  c="$("${C[@]}" -o /dev/null -w '%{http_code}' -X POST "$URL$p")"; [ "$c" = 404 ] && ok "$p off (404)" || no "$p answered HTTP $c"; done
c="$("${C[@]}" -o "$T/u" -w '%{http_code}' "$URL/system/settings/updates/check-global")"
# 2.8.0 removed the in-app updater: the endpoint is gone (404) - older releases answered without a version
if [ "$c" = 404 ]; then ok "update check endpoint removed (404)"
else grep -q '"update_available":false' "$T/u" && ! grep -qi 'version' "$T/u" && ok "update check answers without a version (HTTP $c)" || no "update check reveals details: $(head -c 120 "$T/u")"; fi
"${C[@]}" -D "$T/sh" -o /dev/null "$URL/storage/none.svg"
grep -qi "^content-security-policy:.*sandbox" <(tr -d '\r' < "$T/sh") && ok "/storage served with a sandboxing CSP" || no "/storage without sandboxing CSP"

if [[ "$URL" == https://* ]] && command -v openssl >/dev/null; then
  echo "== TLS ($HOSTPORT)"
  port="${HOSTPORT##*:}"; [ "$port" = "$HOSTPORT" ] && port=443
  ip4="$(getent ahostsv4 "$HOST" 2>/dev/null | awk 'NR == 1 { print $1 }')"; ip4="${ip4:-$HOST}"
  # the client offers everything (SECLEVEL=0), so a refusal is the server's
  tls_ok() { echo | timeout 8 openssl s_client -connect "$ip4:$port" -servername "$HOST" "$@" 2>&1 | grep -qE '^New, TLSv[0-9.]+, Cipher is [A-Z0-9]'; }
  for v in tls1 tls1_1; do tls_ok "-$v" -cipher 'DEFAULT:@SECLEVEL=0' && no "$v accepted" || ok "$v refused by the server"; done
  tls_ok -tls1_2 && ok "TLS 1.2 accepted" || wn "TLS 1.2 refused (or the server is unreachable over IPv4)"
  tls_ok -tls1_3 && ok "TLS 1.3 accepted" || wn "TLS 1.3 refused"
  tls_ok -tls1_2 -cipher 'AES128-SHA:AES256-SHA:AES128-SHA256:DES-CBC3-SHA:ECDHE-RSA-AES128-SHA:ECDHE-ECDSA-AES128-SHA:@SECLEVEL=0' \
    && no "static-RSA / CBC cipher accepted" || ok "static-RSA and CBC ciphers refused"
  echo "== HTTP redirect ($HURL)"
  "${C[@]}" -D "$T/r" -o /dev/null -H 'Host: evil.invalid' "$HURL/login"; tr -d '\r' < "$T/r" > "$T/rr"
  loc="$(sed -n 's/^[Ll]ocation: //p' "$T/rr")"; st="$(head -1 "$T/rr" | awk '{print $2}')"
  if [ -z "$loc" ]; then wn "no redirect from $HURL"
  else
    [[ "$loc" == *evil.invalid* ]] && no "redirect follows a forged Host ($loc)" || ok "redirect target fixed ($loc)"
    [ "$st" = 302 ] && ok "redirect is temporary (302)" || wn "redirect status $st (DURG-FW uses 302)"
  fi
fi

if [ "$BURST" = 1 ]; then
  echo "== Lockout (this test host will be locked out)"
  echo "  waiting 60 s so the nginx sign-in rate limit (12/min) does not answer first..."
  sleep 60
  "${C[@]}" -c "$T/k" -b "$T/k" -o "$T/l" "$URL/login"; tok="$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' "$T/l" | head -1)"
  codes=""
  for i in 1 2 3 4 5 6; do
    codes="$codes $("${C[@]}" -c "$T/k" -b "$T/k" -o /dev/null -w '%{http_code}' -X POST --data-urlencode "_token=$tok" \
      --data-urlencode "email=websec-test@invalid.example" --data-urlencode "password=x" --data-urlencode "durg_captcha=WRONG$i" \
      -H "X-Forwarded-For: 198.51.100.$i" "$URL/login")"
  done
  "${C[@]}" -c "$T/k" -b "$T/k" -o "$T/l" "$URL/login"
  # a blocked sign-in is answered 303 (back to the form with the lockout message)
  if [[ "$codes" == *303* ]] || grep -q 'Too many failed sign-ins from this address' "$T/l"; then ok "address locked out after repeated failures; forged X-Forwarded-For ignored (HTTP:$codes)"
  elif [[ "$codes" == *429* ]]; then wn "nginx rate limit answered first (HTTP:$codes); lockout not reached - run -b again after a minute"
  else no "no lockout after 6 failures with changing X-Forwarded-For (HTTP:$codes)"; fi
  echo "  release on the DURG-CMS host: durgctl unlock --all"
fi
echo "Summary: $P passed, $F failed, $W warnings"
[ "$F" = 0 ]
