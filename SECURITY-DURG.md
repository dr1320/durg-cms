# DURG-CMS security (kit 2.4): the DURG-FW hardening, applied to the console

DURG-CMS manages every DURG-FW, so it holds the keys to the whole fleet. Kit 2.4 gives it
the same protections DURG-FW kit .46 has, or the nearest equivalent for a web application
in containers. Each row names the DURG-FW setting it mirrors.

Files: `security/` (application layer, installed by `scripts/durg-security.sh`),
`docker/nginx/templates/default.conf.template`, `docker/php/php.ini`, `docker/php/zz-fpm.conf`,
`offline/Caddyfile`, `offline/compose.yml`, `offline/tls-cert.sh`, `scripts/durg-secctl.sh`
(the `durgctl` security commands), `scripts/security-env.sh`, `scripts/durg-websec-test.sh`.

## 1. Sign-in and accounts

| DURG-FW | DURG-CMS | Default |
|---|---|---|
| `GUI_LOGIN_CAPTCHA=1` (6 characters, SVG, single use, 5 min, before the password) | Same: dot-matrix SVG (the answer is never in the page as text), single use, 5 min, checked before the password; a wrong answer counts as a failed sign-in | on (`DURG_LOGIN_CAPTCHA`) |
| `durg-captcha off --for 2h --reason` | `durgctl captcha off --for 2h --reason "..."` (max 12 h, switches itself back on, audited) | — |
| sshlockout: 5 failed logins block the source for `MGMT_BLOCK_MINUTES` | 5 failures (password, CAPTCHA, second factor, setup token) from one address in 10 min block that address from signing in for 10 min. The address is the real one: nginx only accepts `X-Forwarded-For` from the HTTPS proxy, and Laravel trusts no proxy header | 5 / 10 / 10 (`DURG_LOGIN_*`) |
| `durg-ratelimit unlock` | `durgctl unlock <address>`, `--all`, `--list` | — |
| `GUI_PW_MIN_LENGTH=12`, `GUI_PW_COMPLEXITY=1` | Every form that uses Laravel's `Password::defaults()` (profile, users, reset, setup): 12+ characters, 3 of 4 classes, no name or e-mail name | on |
| `GUI_FORCE_PW_CHANGE=1` | A user who signs in with a non-compliant password can only use the profile page until it is changed | on (`DURG_PW_FORCE_CHANGE`) |
| `DURG_DEFAULT_PASSWORD` + forced change | No default account. The first administrator can only be created with the setup token the installer prints (`durgctl setup-token`), so nobody else on the network can claim a fresh install | on |
| `GUI_MFA_TOTP` (offered, not forced) | Two-factor sign-in (TOTP) is built in. `DURG_REQUIRE_2FA=admins` or `all` makes it compulsory; off by default for the same reason as DURG-FW (forcing it before enrolment locks users out) | off |
| `LEAST_PRIVILEGE=1` audit | `durgctl security-audit`: global administrators, administrators without 2FA, accounts unused for 90 days or never used | — |
| `GUI_SESSION_TIMEOUT=20` | Idle sign-out after 20 minutes; cookie HttpOnly, Secure (HTTPS mode), SameSite=Strict, session encrypted | 20 min |
| Captive-portal / extra login paths off | E-mailed sign-in links (which skip the password and the CAPTCHA) are off | off (`DURG_MAGIC_LOGIN`) |

## 2. Web front end

| DURG-FW | DURG-CMS | Default |
|---|---|---|
| `GUI_SECURITY_HEADERS=1`, `GUI_CSP` | DURG-FW's Content-Security-Policy (plus the live-update socket and an internal tile server), X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, COOP/CORP; no `X-Powered-By`, no server version; signed-in pages `Cache-Control: no-store` | on |
| `GUI_HSTS=0` until a CA certificate is in place | `DURG_HSTS=1` when the certificate is trusted by every browser | off |
| `GUI_TLS_MIN_12`, `GUI_TLS_POLICY=intermediate` | Caddy: TLS 1.2/1.3, ECDHE with AES-GCM/ChaCha20, X25519/P-384/P-256 | on |
| `GUI_HTTP_REDIRECT=1` (fixed target, 302, also without Host) | Caddy redirects every plain-HTTP request to `https://DURG_PUBLIC_HOST`, 302; the offline kit used the client's Host header with a 301 before | on |
| `MGMT_CONN_RATE=120/10` | nginx: 120 requests per 10 s per source (burst 120), 60 parallel connections; sign-in, 2FA, reset, setup and CAPTCHA 12 per minute | on |
| `MGMT_RATE_EXEMPT`, `durg-ratelimit exempt` | `durgctl ratelimit exempt add <net>` (for an authorised scanner; remove it afterwards) | none |
| `MGMT_ALLOWLIST`, `durg-ratelimit allow` / `enforce on` | `durgctl allow add <net>`, `durgctl enforce on` (refused with an empty list; this host always stays allowed, so the console can always switch it off) | off |
| `GUI_MAX_UPLOAD_MB=25` | nginx and PHP: 25 MB (`DURG_MAX_UPLOAD_MB`); slow-request timeouts | 25 |
| `GUI_PHP_PATHINFO_OFF=1`, PHP only for `.php` | `cgi.fix_pathinfo=0`; nginx runs PHP only through `index.php`, any other `.php` path is 404; FPM `security.limit_extensions=.php` | on |
| PHP hardening (`expose_php`, `allow_url_fopen`, `display_errors`) | Off; `session.upload_progress` off (DURG-FW PHP2Shell mitigation); web requests cannot start programs (`exec`, `shell_exec`, `system`, `passthru`, `popen` disabled in FPM) | on |
| `PHP_MIN_VERSION=8.5.12`, `REBUILD_PHP` | PHP 8.5 (8.5.13 tested); the build refuses anything older than 8.5.12 | 8.5.12 |
| Package refresh before a release (`VULN_REPORT`, `PKG_PIN_STRICT`) | `deps/composer.lock`: every PHP package with a published advisory updated (audit clean on 2026-11-24); offline builds use only the packages and images stored in the offline source store | on |
| `GUI_HIDE_LIB_VERSIONS=1` | The served SweetAlert2 does not announce its version; the library list moved out of the web root to `/usr/share/durg/`. Leaflet stays byte-identical because the pages pin it with SRI hashes (integrity wins over hiding) | on |

## 3. Input, uploads, output

| DURG-FW | DURG-CMS |
|---|---|
| `GUI_HARDEN_PICTURE`, `GUI_UPLOAD_GUARDS`, `GUI_LOGO_MAX_KB=512`, `GUI_LOGO_MAX_PIXELS=1000` | Logo and favicon: PNG/JPEG/GIF by magic bytes only (SVG refused; upstream accepted SVG, a stored-script risk), 512 kB, 1000 px, then **decoded and rebuilt as a new PNG** (closes the polyglot gap DURG-FW lists as known), random file name. `/storage` is served with nosniff and a sandboxing CSP, and never runs PHP |
| `GUI_HARDEN_CONFIG_RESTORE` | DURG-CMS backup restore: size limit (`DURG_RESTORE_MAX_MB`, 16), authenticated AES-256-GCM, only known sections restored (upstream); backup password 12+ characters |
| `GUI_HARDEN_LIVELOG_XSS` (log text rendered as HTML) | Same class of bug: the toast messages rendered server/firewall text with `innerHTML`; they are now escaped. All Blade output was checked: escaped, or JSON with `JSON_HEX_*` |
| `GUI_API_STRICT_BODY` (mass assignment) | Checked: every model uses `$fillable` and the controllers pass validated data only; no change needed |
| `GUI_HARDEN_DESC_FIELD`, `GUI_HARDEN_CRON_PARAMS` | Those values are validated by DURG-FW itself when DURG-CMS writes them (DURG-FW is the system of record) |

## 4. Attack surface, updates, outbound

| DURG-FW | DURG-CMS | Default |
|---|---|---|
| `PLUGINS_OFF_FIRST_BOOT`, `GUI_CAPTIVE_TEMPLATE_UPLOAD=0` | Off unless switched on: `/ws/device/*` agent endpoints (no session, API-key oracle), the public `/system/check-hostname` (CORS `*`) and the server-side URL probe, the sudo-based certificate installer | off |
| `PKG_PIN_STRICT` (only your own repository) | The in-app GitHub updater is off; DURG-CMS is updated only with a (signed) offline bundle (`install.sh --upgrade`) | removed (2.8.0) |
| `IMAGE_SIGN=1` | Offline bundle: `DURG_BUNDLE_SIGN_KEY` signs `SHA256SUMS`; `install.sh` checks it, asks for the key fingerprint once (`--bundle-key`), pins the key in `/etc/durg-cms/bundle.pub`, and then refuses unsigned or differently signed bundles | unsigned until a key is set |
| `DURG_AIRGAP=1` (no outbound except internal) | `sudo durgctl egress on`: the containers can only reach `DURG_INTERNAL_NETS` (iptables `DOCKER-USER`), re-applied by `durgctl start` | off |
| `VULN_REPORT=1` | The image build writes `composer audit` and `npm audit` reports to `/usr/share/durg/` (report only) | on |
| `DURG_CRASH_URL` empty | No telemetry or crash reporting | — |

## 5. Platform (containers instead of FreeBSD)

| DURG-FW | DURG-CMS |
|---|---|
| `CIS_HARDENING`, `HARDEN_PORTS` / ASLR, least privilege for daemons | Every container: `no-new-privileges`. PHP roles: no Linux capabilities, read-only root file system (only storage, `.env` and two tmpfs areas writable), run as `www-data`. nginx: only the four capabilities it needs. Redis now requires a password. Docker's default seccomp profile stays on |
| `INTEGRITY_BASELINE` (`durg-integrity`) | `durgctl integrity`: no file in any container differs from its image (`docker diff`); also part of `durgctl security-audit` |
| `AUDITD=1` | Audit trail: one JSON line per sign-in event (success, failure, CAPTCHA, lockout, 2FA, password reset, logout) and per change (POST/PUT/PATCH/DELETE: who, from where, which route and firewall, result). No request bodies or secrets. `storage/logs/audit-*.log`, 365 days; `durgctl audit` |
| `SYSLOG_TLS_HOST` | `durgctl syslog <host:port> <ca.pem>`: all container logs, with the audit trail, over TLS to the collector (peer verified) |
| `durg-verify.sh --runtime` | `durgctl security-audit` (containers, integrity, file modes, headers, cookies, TLS versions and ciphers, redirect, upload limit, disabled endpoints, allow-list, egress, SELinux, firewalld, SSH, clock, backups, plus the application audit); exit code 1 on any FAIL |
| `durg-websec-test.sh` | `scripts/durg-websec-test.sh https://cms.example` from a test host (`-b` adds the lockout test) |
| `DURG_NTP_MODE=airgap`, clock checks | The security audit warns when the host clock is not synchronised; `durgctl sites` flags firewall clock drift |

## rc11/rc12 security-relevant changes (3.2.0-rc11 / 3.2.0-rc12)

- **HA sync password never sent to the browser.** The firewall API returns the peer password for
  synchronisation in clear text. The High Availability Sync page leaves the field empty and never
  writes the stored password into the page; an empty field keeps the stored password.
  Tested as an administrator: the password is not in the page, saving with an empty field keeps
  it, and the synchronisation still completes (RC11-04, RC11-05).
- **Enrollment refuses an address-changing renewal unless confirmed.** A renewal that names
  another management address is refused ("The firewall moved to a new management address" on
  the page, `--moved` for `durgctl enroll-import --group NAME`). Units with the default host
  name share the site name, and a second factory-fresh unit silently took over the first
  unit's record in the lab. Tested: refused without confirmation, renewed with it (RC11-06).
- **CARP switching from DURG-CMS is confirmed and audited.** The CARP page asks for confirmation
  (it says which firewall takes the shared addresses), sends only what differs, reads the state
  back and writes `carp.change` with before/after to the audit trail for every maintenance /
  enable / disable change. Tested on the lab pair: the roles moved as shown, and a repeat with
  the same state changes nothing (RC11-03).
- **Offline alert after 5 minutes.** A unit that does not answer raises a critical alert after
  5 minutes (was 15), counted from the first failed status poll (every minute) and evaluated
  then; alert mail runs every minute and is sent within a minute. The alert resolves when the
  unit answers again. Tested: alert at 6.1 min, mail received at 7.0 min, resolved 2.1 min
  after power-on (RC11-08).
- **F7 privilege pattern for the report download.** `sites/durg-cms-privileges.csv`:
  "DURG-CMS: Security reports" matches the report download with its query string
  (`api/durgcms/report/download*`, DURG-FW kit 143 fix F7). A report made on a unit is stored
  only when its text matches its fingerprint, and the download is the exact text (audited).

## 6. Not applicable to DURG-CMS

Boot lockdown, kernel module blacklist, console timeout, ICMP timestamp, Unbound identity, SSH
drop-in, Suricata/ClamAV signature bundles, DLP, WPAD, captive portal, menu/brand string
clean-up: these are FreeBSD or firewall-service controls. The DURG-CMS host is a Rocky Linux
server: apply your Rocky CIS profile there; `durgctl security-audit` reports SELinux,
firewalld, SSH password/root sign-in and time sync.

## Operating it

```bash
durgctl security-audit                      # after install, after every change, monthly
durgctl allow add 10.20.0.0/24              # operator networks
durgctl enforce on
sudo durgctl egress on                      # air-gapped sites
durgctl syslog siem.example:6514 siem-ca.pem && durgctl start
# after all administrators enrolled two-factor sign-in:
#   DURG_REQUIRE_2FA=admins in .env, then durgctl restart
```

Settings live in `.env` (`scripts/security-env.sh` lists them, commented, with their defaults);
`durgctl restart` applies changes, `durgctl start` applies log-driver changes.

## What was tested (kit 2.4, 2026-11-24)

A full stack (all eight services, HTTPS profile) was built from AdmixCentral c934fb3 with
every kit patch and run on Docker Engine 29:

- `scripts/durg-websec-test.sh -b`: 42 passed, 0 failed (headers, cookies, CAPTCHA before
  the password, 413 over 25 MB, PHP only via index.php, dot-files, TRACE, disabled
  endpoints, sandboxed /storage, TLS 1.0/1.1 and static-RSA/CBC refused by the server,
  fixed 302 redirect, lockout with forged `X-Forwarded-For` ignored).
- Setup token (wrong token refused), password policy (weak refused), forced change of a
  non-compliant password, `DURG_REQUIRE_2FA=admins`, logo upload (SVG and SVG-as-PNG
  refused; a PNG with appended PHP rebuilt clean and served as image/png).
- `durgctl unlock`, `captcha off/on`, `allow` + `enforce` (another container gets 403, this
  host 200; deleting the last source while enforced refused), `ratelimit exempt`,
  `integrity` (a file added to a container is reported), `egress on/off`, `audit`,
  `setup-token`, `security-audit`.
- Read-only PHP containers: code not writable, storage writable; Redis with password.

Not tested: `durgctl syslog` against a
real collector, signed bundles, SELinux relabelling of `./nginx`. (2.8.1: the online kit `durg-setup.sh`
with its plain-HTTP modes and Docker Desktop mode is retired; the offline `install.sh` is the only installer.)
Previously not tested: `durgctl syslog` against a
real collector, signed bundles, SELinux relabelling of `./nginx`.

Notes: the container start clears Laravel's cache, so a restart ends a CAPTCHA break-glass
window and releases lockouts (fails safe). The build's `composer audit` found 17
advisories in 9 upstream PHP packages (`/usr/share/durg/vuln-report-php.txt` in the
image); updating them is an upstream change.
