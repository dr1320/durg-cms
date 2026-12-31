# DURG-CMS kit changelog

## 3.3.0 — unreleased — configuration history, drift and capabilities

- **Configuration history.** Every backup of a firewall is kept as a version (newest 30 and the approved baseline,
  `DURG_CONFIG_KEEP`), encrypted with `APP_KEY`; an identical one is not stored twice. The single unencrypted copy that
  3.2 and older kept is encrypted at the first start and then deleted. Downloads are audited.
- **Drift.** An administrator approves a version as the baseline, with a reason. Units with a baseline are read every
  night; differences raise an alert (high when users or groups changed) that ends when they are gone or a new baseline is
  approved. The whole configuration is compared, settings DURG-CMS does not know included. The time and user of the last
  save, element order and fields a unit fills in by itself are not differences. Passwords and keys show as "(hidden)".
- **Capabilities.** One page per firewall and one for the fleet show what DURG-CMS can do with a unit: supported,
  untested, stale or unavailable, with the reason. "Refuse untested changes" (off by default) refuses changes on units
  whose release is not on the list of tested releases or was not verified for 24 hours (`DURG_PLATFORM_STALE_HOURS`).
  Lab units accept untested releases. IP blocks, updates, restarts and diagnostics always work.
- **Alert history.** Every alert keeps its steps: opened, severity changed, acknowledged, mailed, held, resolved. A
  problem that returns within an hour reopens its alert instead of making a new one; it is mailed again when it is
  critical, worse, or was already reported as resolved.
- **Maintenance windows** for a firewall, a group or the fleet: alert mails are held, polling and alerts go on, and what
  is still open afterwards is mailed then.
- **New alerts:** an expected VPN connection is down (chosen on the alerts page of a firewall), a gateway with 20 % loss
  or 500 ms delay, and a security summary that has not arrived for an hour although the unit answers.
- **Change plans.** Adding, editing, moving, switching or deleting aliases, firewall rules and NAT rules, one by one or
  for many firewalls, no longer reaches the firewall at once. The change becomes a plan with the exact differences; "Push"
  takes a fresh backup, refuses when these settings changed in the meantime, sends only what differs, reloads the filter
  once and reads the result back. When the firewall refuses an entry, the ones already sent are taken back.
- **Safe apply** (units of DURG-FW build 144 or later): the unit saves its rules before a push and takes the change back by
  itself when DURG-CMS cannot reach it and confirm within `DURG_SAFE_APPLY_SECONDS` (300). Older units have no automatic
  rollback; the plan page says so.
- **IP blocks on the unit** (build 144 or later): blocks no longer change the configuration and end on the unit itself, also
  without DURG-CMS. The alias and rule `durg_cms_block` of older builds are removed once, after the active blocks have been
  moved; this shows once as a difference from the approved baseline.
- `sites/durg-cms-privileges.csv`: `api-durgcms-safeapply` and `api-durgcms-block` (manage tier, 62 rows; the same file is in
  DURG-FW). Units of build 144 give them to the `durg-cms` group themselves.
- **Update campaigns** for firmware (Updates: Update campaigns): canary, pilot, production. A person starts each ring, which
  is possible only when every firewall of the rings before is installed, online, reports again, has a healthy HA state and
  no new critical alert. A failure stops the campaign, also for units of the same ring that have not started. A second
  administrator approves each ring (a ring of lab units needs none); production can be limited to maintenance windows.
- The firmware page pushes directly only to lab units. Signature packs work as before.
- An HA partner is not updated while the other member is being updated by another push.
- **Exposure** (sidebar): a score from 0 to 100 for each firewall, from its stored configuration only. Every point has a reason
  and a remedy, and the version of the rules is shown. Made with every backup and every night.
- **Known vulnerabilities** of the installed packages, from a signed offline pack: FreeBSD VuXML, CISA KEV and EPSS. Make it with
  `scripts/durg-intelpack.sh`, install the public key once with `durgctl intel-key`, import with `durgctl intel-import`. An unsigned,
  altered or older pack is refused; one older than `DURG_INTEL_STALE_DAYS` (30) is marked as old. KEV and EPSS order the
  list and do not change the score. The FreeBSD base system is not covered.
- **Block an address for a group or the fleet** (Exposure: Block an address): typed number of firewalls, reason and end time. It
  acts at once and is listed under Changes until somebody has reviewed it.
- *System: Update* of a unit installs firmware only on lab units; the others need a campaign and a second person.
- **Test lab** (`scripts/test-lab.sh`): DURG-CMS with three simulated firewalls on one computer, and end-to-end tests.
- `scripts/build-offline-bundle.sh` works again without an offline store; `scripts/make-offline-source.sh` takes this repository as
  its source.
- The expected VPN connections of a unit are found again after its update to build 144, which names peers by their key.
- **Two-person approval** for plans that change several firewalls or may affect the management connection. The approval
  belongs to exactly one content, expires with the plan (24 hours) and works once; nobody approves their own plan. A
  global administrator can override in an emergency with a written reason; overrides are logged and reviewed later.
- **Management guard:** plans that touch the alias `durg_cms` or the IP block list, or that block the management tunnel
  or DURG-CMS itself, are refused.
- **Packages updated** (48 in `composer.lock`, among them Laravel 12.78, Symfony 7.4.28 and Guzzle 7.19), because `composer audit`
  reported 72 advisories.
- after rc1: switching an outbound or a 1:1 NAT rule on or off emptied its other settings; only the switch is sent now. This
  fault is older than 3.3. A new firewall rule can be moved; rules with the same number, or none, are numbered first.
- after rc1: a unit that writes empty sections when it saves something no longer makes a waiting plan "stale".
- after rc1: tables of Changes, Exposure and Update campaigns fit on a phone; the check image and the offline bundle build again.
- Corrected with it: switching or moving a rule rewrote it from the list and lost settings the list does not show;
  editing an alias switched it on; an alias the firewall refused was reported as saved; a port or gateway emptied in the
  form stayed in the rule.
- A backup that fails because the unit does not answer is now recorded as failed; it stayed at "running" before.
- Going back to 3.2 after this update: 3.2 cannot read the encrypted versions and makes a new backup.

## 3.2.0 — unreleased — block from an alert, fleet update channel, EAL4 clean-up

- after rc13: **OpenVPN servers can be added and edited.** Both pages always failed before. The form now shows the
  unit's own values and choices, sends only what was changed, and restarts only that server; settings the form does not
  show stay as they are. Disabling or deleting a server stops it first (a deleted server kept running until the next
  restart of the unit's VPN service). A refused change or a failed restart is reported as an error.
- after rc13: **Quality gate** `scripts/check.sh`: one command runs the tests, static analysis (Larastan), code style
  (Pint), ShellCheck, secret scan (Gitleaks), vulnerability audits, licence check and the security layer check, on a
  development machine, in Docker or in GitHub CI, and writes an audit report. A check that did not run is NOT RUN, never
  PASS. Existing findings are in `quality/`; only new ones fail.
- after rc13: `durg-deps.sh` accepts a checkout without `deps/composer.lock` (the repository's own `composer.lock` is
  used). `build-offline-bundle.sh` no longer stops at this step.
- after rc13: **CI and release clean-up**.
  - PHP 8.4.1 is the minimum, as `composer.lock` already required; CI runs on 8.4 and 8.5, releases are built on 8.5
    (the PHP of the container image). CI's former PHP 8.3 job could not install the locked packages.
  - Frontend build packages with published advisories updated (vite, axios, follow-redirects, postcss-selector-parser,
    source-map-js, shell-quote with concurrently).
  - A configuration backup must have the root `<durgfw>`; `<opnsense>` (builds before 26.7.4_114) is refused.
  - `sites/sites.csv.example` added and shipped in the bundle; `make-offline-source.sh` no longer asks for files
    retired in 2.7.0; local site files are git-ignored.
- rc13: **PHP dependency security update** (13 December 2026). `composer audit --no-dev --locked` on rc12 found 33
  published advisories in 7 packages (8 high), all reported after the 3.1.0 audit. Updated within their major versions
  (`composer.lock` and `deps/composer.lock`): laravel/framework 12.73.0 -> 12.77.0, spomky-labs/pki-framework
  1.6.3 -> 1.6.4, spomky-labs/cbor-php 3.4.2 -> 3.5.0, guzzlehttp/guzzle 7.17.0 -> 7.18.0, league/commonmark
  2.10.7 -> 2.10.12, nesbot/carbon 3.15.1 -> 3.15.2, web-auth/webauthn-lib 5.3.17 -> 5.3.19; 36 packages in all
  (mostly Symfony patch releases), one new dependency (spomky-labs/aes-key-wrap). `composer audit`: no advisories.
  No code change. README and SECURITY-DURG.md describe the rc11/rc12 features and security changes.
- after rc13: **Security updates** (31 December 2026): 48 PHP packages in `composer.lock`, among them Laravel 12.78.0, Symfony
  7.4.28 / 8.1.16 / 8.2.3, Guzzle 7.19.2 and phpseclib 3.0.60, because `composer audit` reported 72 advisories.
- after rc13: `build-offline-bundle.sh` and `make-offline-source.sh` build from this repository and its lock files. An offline
  store made before this update holds the old packages: make a new one, or build on a connected machine without a store.
- after rc13: GitHub checks both lock files for advisories on every change and every week, and proposes updates (Dependabot).
- after rc13: **Switching an outbound or 1:1 NAT rule on or off emptied its other settings** (addresses, description) on the
  unit. Only the switch is sent now, for port forwards too, and a refused switch is reported as an error. Check the rules
  that were switched from DURG-CMS before this update.
- rc12: **HA pairs** (lab test of a DURG-FW 142 HA pair; owner decisions of 12 December 2026):
  - **Pair link**: Status > CARP links a firewall with its HA partner (primary / secondary, same group; audited
    "ha.pair"). The header of every page of a paired unit shows "HA primary|secondary · MASTER|BACKUP".
  - **Pair alerts**, from the CARP state DURG-CMS reads from both units every minute: critical "both firewalls
    MASTER" (split roles) and "no firewall holds the shared addresses"; high "the secondary holds the shared addresses"
    (warning while the primary is in maintenance mode); high "CARP priority lowered for 5 minutes" without maintenance
    mode (e.g. a state sync that never completed after a power failure, lab item K13); warning "maintenance mode on".
    They resolve by themselves; the CARP page lists the open ones.
  - **Pair-ordered firmware pushes**: when one push (with reboot) includes both units of a pair, the secondary is
    updated first; the primary starts only when the secondary runs the update and is a healthy standby again
    (online, BACKUP, priority not lowered, not in maintenance). If the secondary's update fails, the primary is not
    touched. The primary waits at most 6 hours.
  - **Secondary banner**: on the secondary's pages whose settings the primary synchronises (aliases, categories,
    rules, NAT, virtual IPs, schedules - as set in the primary's HA settings) a banner says that changes made there
    are overwritten at the next synchronisation, with a link to the same page on the primary.
- rc12: the firewall dashboard's "Packages" section (blank: its fields did not match the unit's answer,
  and it would have listed package names) is replaced by **Security components**: intrusion detection (profile, detect /
  prevent, signature age), application detection, antivirus (engine, web-proxy scanning, signature age), AI assistant,
  file integrity, web GUI certificate and disk, each with OK / Check / Attention / Off, from the security summary DURG-CMS
  already collects every 5 minutes (no extra call to the firewall; last known values with their age when offline). The
  installed software stays under System > Plugins & Packages. Owner request of 12 December 2026.

- rc11 (lab test of a fresh DURG-FW 142 HA pair under DURG-CMS, owner decisions of 12 December 2026):
  - **CARP maintenance mode and "Enable CARP" now reach the firewall.** rc10 reported "CARP status updated" without
    sending anything. The page asks for confirmation (it says which firewall takes the shared addresses), sends only
    what differs, reads the state back and writes "carp.change" with before/after to the audit trail.
  - **CARP page shows the role** of the firewall (holds the shared addresses / standby / split roles) and the state,
    skew, demotion and maintenance of each shared address (rc10 listed only the configured addresses).
  - **High Availability Sync page no longer puts the peer's password into the page** (the firewall API returns it in
    clear text; read-only users were already excluded). The field stays empty; an empty field keeps the stored password.
  - **Company is now called Group** in every text users see (menus, headings, filters, roles such as "Group Admin",
    messages). The pages are served under /groups; old /companies addresses redirect. The per-firewall menu entry for
    interface groups reads "Interface Groups". `durgctl enroll-import --group NAME` (`--company` still accepted).
    Model, database and route names are unchanged. The status export (CSV) names its first column "group" (was "company").
  - **Enrollment refuses a renewal that names another management address** unless confirmed ("The firewall moved to a
    new management address" on the page, `--moved` for durgctl): units with the default host name share the site name
    "DURG-FW", and a second factory-fresh unit silently took over the first unit's record in the lab.
  - **Unit offline alert after 5 minutes** (was 15): counted from the first failed status poll (every minute) and
    evaluated then, critical, mailed within a minute (alert mails now run every minute, were every 5), resolved when
    the unit answers again. The first rc11 build still evaluated it in the 5-minute summary run (11 minutes in the lab).
  - **Alert mails were not sent at all when the mail language had never been saved** (settings from an older version or
    written by a script): the mailer stopped on the missing setting. It now defaults to English, as documented.
  - Status dashboard: the Services and VPN tiles open their pages (they were links to nowhere).
  - sites/durg-cms-privileges.csv: "DURG-CMS: Security reports" matches the report download with its query string
    (`api/durgcms/report/download*`, DURG-FW kit 143 fix F7).
  - Package-name scan of every page for two units: the only names left are data reported by the firewall (logs,
    process list, package list, configuration backup) and the source-OS choice of a rule; none in DURG-CMS's own texts.

- rc10: Security reports made on the units (DURG-FW 4.0.42: manual and scheduled, archived on the unit with their
  SHA-256 fingerprint) are collected every hour and listed on the firewall's report page ("Reports made on the
  unit"); a report is stored only when its text matches its fingerprint, and the download is the exact text
  (audited). Units enrolled before 4.0.42 need a renewed enrollment for the new read-only privilege
  "DURG-CMS: Security reports" (api-durgcms-reports); the page says so. sites/durg-cms-privileges.csv lists it.
  Owner decision of 12 December 2026.

- rc9: the AI language model is shown by a functional name only ("language model" on the fleet dashboard, "DURG AI
  language model (<sha256 prefix>)" in the unit details and durg:verify-unit), never by the third-party model name that
  units up to DURG-FW 4.0.40 report; a one-time migration rewrites the stored unit summaries. Owner decision of
  11 December 2026.

- rc8: the DNS servers of a unit using its own resolver read "Local (recursive resolver)" (was "Local (Unbound
  recursive)"); a one-time migration rewrites the titles and advice of antivirus alerts stored before rc7 (ClamAV ->
  antivirus engine / Antivirus signatures). Found by the rendered scan of every page against the 137 unit.

- rc7: no package or daemon names in the interface, as on DURG-FW: the Services page shows the functional name
  only (it showed clamd, squid, suricata, frr, monit ... next to the description); "ClamAV" on the dashboard reads
  "Antivirus"; the IDS custom-rules text says "intrusion-detection rules" instead of "Snort/Suricata rules";
  "pfInfo" reads "Packet Filter Info" in the menu and on the page. Found by a rendered scan of every page: a unit
  that does not answer no longer shows the cURL text with the API path (/api/unbound/..., /api/monit/...) - the page
  says "The firewall did not answer" and the details go to the log; an API error without a message shows no raw
  response body; the antivirus alerts say "antivirus engine" / "Antivirus signatures" instead of ClamAV and c-icap.

- rc6: the firmware baseline alert never cleared: DURG-FW reports its version with the architecture
  ("4.0.34-amd64") and it was compared literally with the baseline ("4.0.34"). The architecture suffix is now
  dropped before the compare and in the fleet table (found in the build 134 test, CMS-08).

- rc5: a firmware reinstall ("Reinstall the same release") was shown as installed while the unit was still about to
  reboot (the release matches before and after). For a reinstall only the unit's own "installed" counts; DURG-FW
  (kit .57) reports it after a boot that came after staging.

- rc4: a firmware push stopped after 11 pieces with "No space left on device": each 4 MB piece is sent as ~5.6 MB
  of JSON through a temporary stream that spills to the containers' 64 MB /tmp and is freed only when PHP collects
  reference cycles. Now at most 8 pieces per step and a collection after each piece (found in the build 129 test).

- rc3: install and upgrade write this host's own addresses into `DURG_NEVER_BLOCK` (once; an existing value is
  kept). A unit sees DURG-CMS connect from one of them, and APP_URL alone (often `localhost` or a name) did not
  stop "Block IP" from cutting the management connection. Add NAT addresses by hand.
- rc3: `durgctl backup` (and so `install.sh --upgrade`) leaves the update packs out of the backup: a firmware pack is
  several GB and would fill the disk; import them again from their media after a restore (a push of a missing
  pack says so).

- rc2: `durgctl fwpack-import` writes the incoming pack into the pack directory and renames it into place, so a
  firmware pack of several GB needs its size in free space once (it needed twice); the `.sha256` is checked before
  the pack is stored.
- **Block IP from an alert** (dashboard, alert details): the source an alert names (IDS source with 100+ alerts,
  failed-login sources) can be blocked on that unit for 1 h, 4 h, 24 h, 3 days, 7 days or 30 days. DURG-CMS keeps
  one host alias `durg_cms_block` and one floating rule (block, quick, inbound, IPv4+IPv6, logged) on the unit,
  both created on first use; the block is in the unit's configuration, so it survives a reboot. `durg:ip-blocks`
  (every minute) takes expired addresses off the unit and retries units that cannot be reached. A block can be
  removed at once. Never blocked: DURG-CMS itself (APP_URL), the unit's own address, `DURG_NEVER_BLOCK`
  (addresses/CIDR), loopback, link-local, multicast and reserved ranges; only the addresses the alert names.
  Not for read-only users or monitor-tier units; tenant checked; every block, extension and removal is in the
  audit trail with its comment. Settings: `DURG_IP_BLOCK`, `DURG_IP_BLOCK_MAX_HOURS`, `DURG_IP_BLOCK_MAX_PER_UNIT`.
- **Updates: the fleet update channel** (sidebar Updates, global administrators), two kinds of pack brought to
  the DURG-CMS host on verified media and imported there (a `.sha256` next to the file is checked, or `--sha256`):
  - **Signature packs** (durg-sigpack.sh, `durgctl sigpack-import PACK.tgz`): IDS/IPS rules and antivirus
    databases. Refused: not a tar.gz, links or special files, absolute or `..` paths, no SHA256SUMS/PACK-INFO.
    The unit checks every file and reloads IDS and antivirus. The page shows each unit's signature ages.
  - **Firmware updates** (durg-updatepack.sh, `durgctl fwpack-import PACK.tar`): the signed base, kernel and
    packages sets of a DURG-FW build with UPDATE-INFO. Refused: other files, a set without its signature, an
    UPDATE-INFO without DURG-FW and a core release. The unit refuses an older release (the same one only with
    "Reinstall"), verifies every set signature against the repository keys it trusts (and the pack signature
    when it has update-signing.pub) and stages the upgrade with `durgfw-update -u -l`; "Reboot when staged"
    restarts it at once, otherwise it is installed at the next reboot. DURG-CMS follows the unit through the
    reboot (no answer is expected for a while, at most 2 hours; a staged unit is checked for 7 days) until it
    reports the new release. The page shows each unit's DURG-FW version against the baseline.
  A pack is pushed to all units, one company's units or chosen units, in 4 MB pieces (`PushUpdatePackJob`, short
  re-queued runs); each pack is stored once (by SHA-256); one update at a time per unit; monitor-tier units are
  skipped. Needs DURG-FW kit .56 (`api/durgcms/sigpack`, `api/durgcms/fwupdate`) and the privileges
  `api-durgcms-sigpack` / `api-durgcms-fwupdate` (manage tier, in `sites/durg-cms-privileges.csv`; renew the
  unit's enrollment file once). Audit: updatepack.import, .push, .installed, .failed, .delete.
- **Performance Tuning removed** (EAL4 gap G-CMS-4): the card under Settings, its three routes, the controller and
  `system:retune` read bare-metal supervisor and PHP-FPM files that do not exist in the container deployment.
  Worker count: `DURG_WORKERS` in `.env`.
- **socket.io-client dropped** (EAL4 gap G-CMS-5): laravel-echo names it as a peer, but DURG-CMS uses the Pusher
  protocol (Reverb) only. `.npmrc` sets `legacy-peer-deps=true`; socket.io-client, engine.io-client,
  socket.io-parser, engine.io-parser, @socket.io/component-emitter, ws and xmlhttprequest-ssl are gone from
  `package-lock.json` and the stored `node_modules` (the `ws` override is no longer needed).
- Tests: `IpBlockTest` (7), `UpdatePackTest` (7); whole suite 174 tests.

## 3.1.0 — 2026-12-02 — Home page, richer dashboard, any SMTP server, alert mails, no trust-on-first-use
For DURG-FW 4.0.25 (build 125) and later; works with 4.0.21+ (newer fields are shown when a unit sends them).
- **Home page** (the page after sign-in): security posture score 0-100 with the reasons (open alerts, offline
  units, six controls) and its change over 7 days; fleet at a glance; a briefing written from the fleet data and
  the audit trail (offline units, sources seen at several units, old signatures, expiring certificates, changes
  made at night, failed sign-ins, attacks blocked); sites worst first; top risks with the recommended action;
  the last 24 hours (alerts, CMS changes and sign-ins - the latter two for global administrators only); the
  previous sign-in of the account and failed attempts since.
- **Dashboard**: threats per day for 7 days; source addresses seen at several units; response (average time to
  acknowledge, open alerts by age); AI assistants (units, suggestions waiting, rule-draft accuracy, models);
  compliance matrix (each unit against firmware, integrity, backup, certificate, IDS/IPS, signatures).
- **Mail through any SMTP server** (Settings > Email): server, port, security (TLS, STARTTLS required, or none
  for an internal relay - with a warning), optional login and trusted CA. With TLS the certificate is always
  checked. The password is stored encrypted and never shown. The test mail says why it failed. The cloud mail
  API providers (Mailgun, SES, Postmark, Resend) are removed with their package.
- **Alert mails**: critical at once (also in quiet hours), high grouped every 5 minutes, warnings as a daily
  summary at 08:00, optional mail when alerts are resolved; English, Hindi or both; an alert is mailed once.
- **No trust-on-first-use**: the status job, Add Firewall and the old auto-enroll migration no longer pin the
  certificate a unit presents. A unit needs its enrollment-file pin (or a CA-trusted certificate); an unpinned
  self-signed unit is shown offline with the reason.
- **DURG-FW 4.0.25 support**: block statistics of the status summary (schema 2), AI model and accuracy per unit
  (needs the AI privilege, DURG-FW 4.0.26), refusals of the unit (password policy, validation) shown readably.
- **Tunables** (System > Settings > Tunables) work on DURG-FW: list, add, change, delete, applied at once.
- **Privilege list** (sites/durg-cms-privileges.csv, used by DURG-FW enrollment): monitor tier + `page-services-durgai`
  (AI status, model and accuracy on the dashboard), manage tier + `page-system-advanced-sysctl` (Tunables). A unit
  enrolled with an older list shows why the page is empty; a new enrollment file adds the privileges.
- **Tools**: `php artisan durg:verify-unit <id>` (end-to-end acceptance check of one firewall),
  `verify:aliases --firewall=<id>`, `durg:alert-mail [--digest]`.
- **Clean-up**: the upstream name is gone from the code and settings (version shown as 3.1.0, not v0.5.3);
  backups are written as DURG3 (older ADMX2 backups still restore); the GitHub updater command and the
  upstream CI workflow are removed.
- **Time zone**: `install.sh` sets `APP_TIMEZONE` from the host (install, and on upgrade when missing); before 3.1
  the application ran in UTC, so audit times, the home page and night-time change counts were in UTC. The
  home page names the zone of its times.
- **Sign-in warning banner** (Common Criteria FTA_TAB.1): the same advisory text as DURG-FW, set with
  `DURG_LOGIN_BANNER` (empty switches it off).
- **durgctl backup / restore**: the database password is passed in the environment, not on the command line
  (it was visible in the process list of the database container).
- Tests: the whole suite passes (157 tests; 51 failed in 3.0.0, mostly test set-up and outdated expectations).

## 3.0.0 — 2026-11-29 — Single pane of glass: details everywhere, reports, Layer 7, AI
Builds on 2.9.0 (fleet dashboard, never released on its own) and its end-to-end test against DURG-FW 4.0.21.
- **Details on every list.** One details panel for the dashboard alerts, the IDS alerts of a firewall
  (time, source and destination with ports, protocol, interface, signature id, category, severity, action,
  application, flow id) and the system log lines. Everything from a unit is shown as text.
- **Alerts of one firewall** (Status › Alerts): open, resolved and all of the last 90 days, with details,
  evidence, recommended action and acknowledgement; linked from the dashboard table and each alert.
- **Security reports** (sidebar Reports; Status › Security report per firewall): all units, one company or
  one firewall; last 24 hours, 7 or 30 days; on screen, **PDF** (dompdf, nothing fetched while rendering) and
  **CSV** (formula-safe). Contents: alert counts and history with acknowledgements, IDS/IPS, applications,
  antivirus, failed logins, top lists, availability per unit, compliance, units, actions from the audit trail.
  New table `firewall_daily_stats` (one row per unit and day; offline minutes for availability).
- **Layer 7 application control** (IDS page › Applications): every DURG-FW application rule set (YouTube,
  WhatsApp, Telegram, TikTok, VPN services, remote access, ...) set to Alert, Block (IPS mode) or Off per
  firewall; applied at once and written to the audit trail (`ids.application`).
- **Applications and AI on the dashboard**: applications detected and blocked, top applications, AI findings
  waiting, AI state per unit; new alert "AI assistant: N findings wait for a decision" (high when a finding is
  high). From DURG-FW 4.0.22 (status summary with applications, AI and components).
- **IDS page fixes**: the alert list counted and looped over the API envelope (total/rows) instead of the
  alerts and would have failed on the first real alert; reconfigure, rule update, start and restart get 180 s
  (a large rule set takes minutes; the page showed a false "Failed"); the monitored interfaces and the pattern
  matcher (ac-ks) can be set. A gateway on LAN is no longer shown as "WAN".
- **Dependencies**: dompdf 3.1.6; Symfony packages updated to the patched releases (11 advisories,
  CVE-2026-133743 to -134792: http-client, http-kernel, mailer, routing, serializer). `composer audit`: none.
- Tests: `Cms300FeaturesTest` (7), `FleetDashboardTest` (8).
- version 3.0.0

## 2.9.0 — 2026-11-29 — Fleet dashboard: alerts, threats, signature freshness, compliance
- **New home page.** The dashboard now shows what needs attention instead of cards: tiles for units,
  offline, Critical / High / Warning alerts and firmware on the baseline; a "Needs attention" list with
  details and the recommended action; threats of the last 24 hours (IDS/IPS alerts, alerts dropped by the
  IPS, antivirus detections, failed logins, alerts per hour, top signatures and sources); the age of the IDS
  rules and ClamAV databases on every unit; compliance (firmware baseline, file integrity, configuration
  backup, certificate, IDS running, signatures current); the fleet table. Global admins can narrow it to
  one company; everybody else sees their company's units only. The per-unit cards stay on the Firewalls page.
- **Security summary of each unit, every 5 minutes** (`CollectSecuritySummaryJob`, scheduler
  `firewall-security-summary`). DURG-FW 4.0.21 and later answer one read-only call,
  `api/durgcms/status/summary` (privilege `api-durgcms-status`, held by both tiers). Older units: the IDS
  part comes from the IDS API (manage tier); the dashboard says which units need 4.0.21. Only known keys
  with checked types are stored (`firewall_summaries`).
- **Alerts** (`firewall_alerts`): opened when a rule matches, updated while it keeps matching, closed when
  it no longer does. Critical: changed system files, unit offline over 15 minutes, expired GUI certificate.
  High: IDS high-severity alerts, one source with 100+ IDS alerts, IDS or antivirus stopped while enabled,
  signatures older than 30 days, 20+ failed logins, gateway down, disk 90 %+, certificate within 7 days.
  Warning: firmware differs from the baseline, configuration backup failing or older than 35 days,
  certificate within 30 days, disk 80 %+, signatures 8-30 days old, antivirus detections, 5+ failed logins,
  integrity baseline missing or changed by a package update. An unreachable unit keeps its other alerts.
- **Acknowledge** with a comment (not read-only users; own company only): the alert leaves the counts and
  the audit trail records who, when and why (`alert.acknowledge`). A worse severity asks again.
- `sites/durg-cms-privileges.csv`: `api-durgcms-status` (monitor tier, so both tiers).
- Tests: `FleetDashboardTest` (8 tests: summary, IDS-API fallback, unreachable unit, rules, offline unit,
  re-acknowledgement, job, tenant scope and acknowledgement).
- version 2.9.0

## 2.8.2 — 2026-11-28 — DURG-FW product version
- **The firewall's own version.** From DURG-FW 26.7.4_119 every unit carries a product version of the
  form major.minor.build (4.0.119). DURG-CMS shows that on the dashboards, the firewall list, the site
  status board and the status export, and the status board compares it with the baseline
  (`durgctl baseline 4.0.119`). Units with only a bare display version (26.7.4_118 and older show "4")
  keep their build number (26.7.4_118) as before; the build of every unit stays available as `release`.
- **WireGuard status without the missing configd action.** DURG-FW 26.7 has no `wireguard status`
  action: every VPN › WireGuard page view logged "action wireguard.status not found" on the unit and showed
  the status as unknown. The status now comes from the WireGuard settings and the running instances.
- Test: `test_release_label_prefers_full_product_version`.
- version 2.8.2

## 2.8.1 — 2026-11-28 — HTTPS only everywhere, one installer
- **Online kit retired.** `durg-setup.sh` (with its plain-HTTP `local`/`lan` modes, Caddy local CA and
  Docker Desktop mode), `docker-compose.yml`, `docker-compose.desktop.yml`, `docker/Dockerfile`,
  `docker/caddy/Caddyfile` and `README-DOCKER.md` are removed. They cloned upstream from GitHub and
  patched it with the scripts retired in 2.8.0, so they no longer installed this product. The air-gapped
  bundle (`install.sh`, `durgctl`) is the only installer: HTTPS only, port 80 only redirects.
- **`https://localhost` on every client.** A "this computer only" install also listens on the IPv6
  loopback (`compose.ipv6.yml`, written by `install.sh` when the host has `::1`); before, `localhost`
  resolving to `::1` first was refused by clients without IPv4 fallback (curl, scripts).
- **Sign-in page websockets over wss** on the same origin (the layout defaulted to `ws://…:8080`).
- **Security audit:** a plain-HTTP `APP_URL` is now a FAIL (was a WARN pointing at the online kit).
- **Upstream leftovers removed:** the bare-metal host wizard (`upgrade_admixcentral.sh`,
  `scripts/security_upgrade/`, `tests/Upgrade/`, `scripts/fix-perms.sh`, `docs/`), certificates of an
  upstream site (`ssl/`), `certs.env`, `supervisor-reverb.conf`, a Windows patch script, the retired
  `durg-fw-compat.sh` / `durg-fw-look.sh`. `README.md` describes DURG-CMS.
- `scripts/offline-store-build.sh` again equals the store's `build.sh` (it had fallen behind since 2.7.0).
- Test: `test_https_only_deployment`.
- version 2.8.1

## 2.8.0 — 2026-11-28 — DURG-FW only in the code: pfSense removed, DurgFW names
- **pfSense code removed.** The API layer (`FirewallApiService`, was `PfSenseApiService`) keeps only the
  DURG-FW path: the pfSense HTTP transport (REST v2, token login) and about 200 pfSense branches and the code
  behind them are gone (3,885 -> 2,608 lines); controllers, jobs and pages lose their pfSense branches; SSH
  config backup, token authentication, the pfSense REST API package page (it also contacted GitHub), the
  `pfSense-upgrade` bulk action, API-key creation from web GUI passwords and the SSH host-key verifier are
  removed. Add/Edit Firewall store only the API key and secret of the durg-cms API user.
- **DurgFW names:** `OpnSenseApiService` -> `DurgFwApiService`, `isOpnSense()` -> `isDurgFw()`, all
  `OpnSense` identifiers and test classes renamed; the stored type is `durgfw` (migration; SSH and token
  fields are cleared). Comments and messages no longer name pfSense or OPNsense (only the backup check still
  accepts the `<opnsense>` root that DURG-FW builds before 26.7.4_114 write).
- **Optional upstream features removed from the code** (they were switched off): e-mailed sign-in links,
  the `/ws/device` agent endpoints, the in-app updater from GitHub (banner, Customization card, routes,
  `UpdateService`); the feature gate that switched them off is gone with them.
- **Build:** `durg-fw-compat.sh` / `durg-fw-look.sh` patched the upstream source and no longer apply to this
  fork; they are kept as history and not run. The security overlay and branding are still checked.
- Tests: no regression against 2.7.0; tests of removed pfSense/upstream features dropped, the security tests
  adapted to DURG-FW (API key and secret instead of a token).
- version 2.8.0

## 2.7.0 — 2026-11-28 — enrollment in the application, one source of truth, tidy menus
- **Import enrollment file** (Firewalls, Add Firewall): upload the encrypted file a DURG-FW makes on
  System › DURG-CMS; DURG-CMS decrypts it with its enrollment key and adds the firewall with API
  key/secret, certificate pin, tier and API-user expiry. Nobody sees or types the key. A newer file of
  a known site (Renew, tier change) installs the new key; a replayed file changes nothing; an older
  file, a file for another DURG-CMS, a plaintext file or a non-DURG-FW record is refused.
  `durgctl enroll-import FILE --company NAME` does the same on the host (same code). The keypair is
  mounted read-only into the application container, readable by its service user only (root:82 640).
- **One source of truth:** site, tier, API-user expiry and enrollment date are stored with the firewall
  (migration). No more `sites.csv`, `keys/`, `pins.csv`, `tiers.csv` or `wg-keys.csv` files:
  `durgctl sites` checks the firewalls DURG-CMS manages (exported into a throw-away container),
  `durgctl baseline <release>` sets the expected DURG-FW release (status board and site check),
  `durgctl wg-keys` prints the WireGuard keys for the hub.
- **Monitor tier is read-only:** on the pages of a monitor-tier DURG-FW every write is refused
  (HTTP 403 with a clear message) and the edit buttons are hidden; a badge shows the tier.
- **Menus show only what works:** 19 features the DURG-FW API does not offer to DURG-CMS (DHCPv6,
  Dynamic DNS, L2TP, pf top, ...) are no longer in the menu; 6 routes to code that never existed
  (HTTP 500) are removed.
- **Site status board:** API-user expiry (warning 30 days ahead) and tier per site, the baseline
  release, a filter for expiring API users, and **Export CSV**.
- **Web certificate:** administrators see a warning on the dashboard 60 days before it expires; the
  security audit checks it. Customization shows the address and certificate (set on the host with
  `durgctl url` / `durgctl cert`) instead of the bare-metal site-address and Let's Encrypt installer,
  which is removed with its privileged sudo helpers, the hostname probes and their routes.
- **One installer:** the bundle's `install.sh`. The upstream bare-metal installers
  (`install_admixcentral.sh`, `scripts/install.sh`, `scripts/setup_reverb.sh`,
  `scripts/setup-ssl-permissions.sh`, `scripts/privileged/`) are removed.
- **Build checks instead of patching:** the kit patch scripts and the branding only verify that the
  committed source contains every patch; the build stops on any difference.
- Docs: `opnsense-version`/display-version baseline instructions replaced; README section 5 and
  sites/README.md describe the new flow.
- Tests: enrollment import/renew/replay/older file, foreign/plaintext/wrong-product refusal,
  monitor tier read-only; the test of the removed certificate installer is dropped.
- version 2.7.0

## 2.6.5 — 2026-11-27 — HTTPS only, no map, DURG-FW only
- **HTTPS only, certificate as on DURG-FW.** The installer creates a self-signed certificate on
  the host (RSA 3072, 2 years, `C=IN, O=DURG NGFW, OU=DURG-CMS, CN=<host>`, names: the host,
  `localhost`, `127.0.0.1`, `--san` values) and prints its SHA-256 fingerprint. No local CA to
  distribute any more. TLS 1.2/1.3, DURG-FW "intermediate" policy, secure cookies, no server
  header; port 80 only redirects (fixed target); the application port is no longer published.
  HSTS only with an imported certificate. `durgctl cert` shows it, `--renew` makes a new one,
  `--import cert.pem key.pem` uses one issued by your organisation. The certificate is in
  `durgctl backup` and is restored. Plain-HTTP modes (`./install.sh`, `--lan`) are gone:
  `./install.sh` is HTTPS for this computer only; `--upgrade` switches an HTTP install to HTTPS.
- **No map.** The world map (firewall list, companies), the company and firewall location maps
  and the map picker needed map tiles from the internet. They are replaced by a **site status
  board** (per firewall, grouped by company, problems first: online/offline and last check,
  DURG-FW release against the fleet's, last backup age, certificate trust; filters), a
  **site details** card on the firewall dashboard, and a plain address field. The online
  address search (ArcGIS, OpenStreetMap Nominatim) and the Google Maps links are removed, with
  their routes; the map library (Leaflet) is no longer built in; `DURG_MAP_TILE_URL` is gone.
  Address fields were read-only (filled only by the online search) and can now be typed in.
- **DURG-FW only.** Add/Edit Firewall offer no pfSense choice; the server refuses another type
  (`os_type`). Pages and messages say DURG-FW instead of OPNsense ("DURG-FW API error",
  "API key"/"API secret", ...). The pfSense code paths stay in the source but are unreachable.
- Regression tests: other firewall types refused; no map/geocoding in any view.
- version 2.6.5

## 2.6.4 — 2026-11-27 — dashboard system information of a DURG-FW
- **Version** shows the release (`CORE_PKGVERSION`, e.g. `26.7.4_117`) instead of the display
  version from `system_information` (`4-amd64`).
- **REST API** shows `DURG-FW API` for a DURG-FW (`OPNsense Core` only for OPNsense).
- **CPU** shows the model and the number of threads from `api/diagnostics/cpu_usage/get_c_p_u_type`
  (covered by the dashboard privilege of the `durg-cms` group) instead of `Unknown` and a fixed 4.
- **BIOS** shows `Not available` (the firewall API does not report it) instead of `Unknown`.
- The cached system information is refreshed on upgrade (cache key v10).
- version 2.6.4

## 2.6.3 — 2026-11-27 — adding a DURG-FW in the web UI, live status
- **No cache-buster query on firewall API calls.** Every GET to a DURG-FW/OPNsense firewall carried
  `?_t=<time>`. DURG-FW (as OPNsense 26.7) matches API privileges against the full request URI, and
  the `durg-cms` group's dashboard privilege lists exact URLs (`api/diagnostics/system/system_time`,
  `system_resources`, `system_disk`, ...), so these calls got HTTP 403 with the query. Effect with the
  least-privilege `durg-cms` key: **Add Firewall failed** ("Connection failed: Firewall returned an
  unsuccessful status response"), and General Setup, HA sync and CARP status showed 403. The
  query is removed (status poll, interface overview and the central request method). Regression
  test added (`RegressionSecurityTest`). pfSense firewalls are unchanged.
- **States summary page** (Diagnostics): DURG-FW answers with the state list; the page crashed
  (HTTP 500). It now shows the number of states, total and per protocol.
- Found in the end-to-end test of the released 2.6.2 bundle against DURG-FW 26.7.4_117 through the
  web application (setup, sign-in, Add Firewall, every firewall page, status, alias add/apply/delete,
  configuration backup `<durgfw>`). The earlier tests used the site tools and single API calls,
  which send no `_t`.
- version 2.6.3

## 2.6.2 — 2026-11-27 — compatibility with the renamed DURG-FW (26.7.4_114 and later)
- **Configuration backups of renamed units.** DURG-FW 26.7.4_114 and later (complete rename,
  build 117 tested) write the configuration root `<durgfw>` instead of `<opnsense>`. The
  backup job accepted only `<opnsense>` and marked every backup of such a unit as failed.
  It now accepts either root and still rejects an answer without one (a login page, an
  error page). Two regression tests added (`RegressionSecurityTest`).
- Tested end to end against an installed DURG-FW 26.7.4_117: enrollment import (manage
  and monitor tier, renew, revoke), `durgctl sites --privileges` (44/44 manage, 6/6 monitor),
  the 58 read-only API calls DURG-CMS makes (all answer; monitor tier: writes 403), alias
  write/apply/delete through the Laravel HTTP client as DURG-CMS sends it, backup download.
- No other change was needed: the API paths, the product answer (`DURG-FW`, display version
  4, release in `CORE_PKGVERSION`) and the privilege names are unchanged by the rename.
- `durgctl enroll-import` also prints the pin in the form the Add Firewall page expects
  (`sha256//...=`); `pins.csv` is unchanged.
- version 2.6.2

## 2.6.1 — 2026-11-25 — compatibility fixes from the end-to-end test with DURG-FW 26.7.4
- **Diagnostics calls use the 26.x URL form.** OPNsense 26.x accepts only the snake_case form of
  `api/diagnostics/interface/*` and `api/diagnostics/system/*` for an API user without
  `page-all` (the `durg-cms` group): the camelCase form (`systemInformation`, `getArp` ...) got
  HTTP 403. Changed in the dashboard (system time, resources, disk, interface statistics), ARP,
  NDP, routes, CARP status, the privilege probes and `durgctl sites`. snake_case also works on
  older OPNsense releases.
- Endpoints removed in 26.x: user list `api/auth/user/search` (was `searchUser`), configuration
  history `api/core/backup/backups/this` (answer `{"items": [...]}`); probe for Trust:
  Revocation `api/trust/crl/search`.
- **Version check**: DURG-FW reports a short display version ("4"). `durgctl sites` now compares
  the unit's release (`CORE_PKGVERSION`, e.g. 26.7.4_112) with `sites/baseline.txt`;
  `enroll-import` no longer warns about the display version.
- `durg-cms-privileges.csv` probe column updated (the 54 privileges are unchanged); the same
  file ships with DURG-FW kit .48.
- Pin check hint: the DURG-FW web GUI certificate is `/usr/local/etc/lighttpd_webgui/cert.pem`.
- A tier change on a unit (System › DURG-CMS, Enroll with another tier) writes no new file:
  renew there afterwards, so that `tiers.csv` here gets the new tier (see sites/README.md).

## 2.6 — 2026-11-25 — DURG-FW kit .47: enrollment chosen per site (web GUI page)
- DURG-FW kit .47 enrolls a unit on the new page **System › DURG-CMS** (or with
  `durg-cms-enroll`). The tier, the DURG-CMS address(es) (also host names), the access-rule
  interfaces and ports and the management tunnel are chosen per site, the enrollment
  certificate is installed on the unit at run time. The enrollment record is unchanged
  (`durg-cms-enroll/1`), so DURG-CMS 2.5 imports it too; 2.6 adds:
- **`durgctl enroll-import`** records the tier of each site in `sites/tiers.csv`, checks
  that `group_tier` is manage or monitor, and says so (info, not a warning) when a site has
  no management tunnel or is monitor-tier (configuration changes are refused there, HTTP 403).
- **`durgctl sites --privileges`** probes only the monitor privileges on monitor-tier sites,
  so a monitor site is no longer reported as PRIVS (missing privileges).
- Tested against a kit .47 enrollment file (monitor tier, host-name CMS address, tunnel,
  GUI on port 8443 -> `mgmt_url=https://IP:8443`).

## 2.5 — 2026-11-24 — PHP 8.5, updated PHP packages, fully offline builds
- **PHP 8.5** (8.5.13 tested), as on DURG-FW; the build refuses anything older than
  8.5.12 (`PHP_MIN_VERSION`, the DURG-FW PHP2Shell floor).
- **PHP packages updated** (`deps/composer.lock`, applied by `scripts/durg-deps.sh` over
  the exact upstream lock only): the 17 advisories `composer audit` reported in 9 packages
  are fixed: Laravel 12.69 -> 12.73, Fortify 1.39 -> 1.43, Symfony 7.4.23 / 8.1.11,
  league/commonmark 2.10.7, phpseclib 3.0.59, Guzzle 7.17, Reverb 1.14 (72 packages, all
  within their major versions). `composer audit` and `npm audit`: nothing found.
- **Offline source store** (`scripts/make-offline-source.sh`, once on a connected machine):
  the patched source as a git repository, PHP and npm packages, browser libraries, every
  base image (as `durg.local/...`, so a build can never fall back to a registry), runtime
  images and the Docker binaries for target hosts. Its `build.sh` builds the images and the
  deployable air-gapped bundle with `--network none`; tested with no network, no cached
  images and no build cache. `docker/Dockerfile.offline`, `docker/Dockerfile.phpbase`,
  `offline/README-OFFLINE-BUILD.md`; `build-offline-bundle.sh` has an offline mode.
- Fix: the first-administrator setup refused a host name without a dot (the default
  `localhost` install); in containers the field is informational and no longer checked.
- Fix: setup no longer fails with a server error when the host name field is absent.
- `durgctl artisan tinker` works with the read-only containers (`XDG_CONFIG_HOME=/tmp`).

## 2.4 — 2026-11-24 — the DURG-FW kit .46 security controls, in DURG-CMS
Full mapping, defaults and operation: `SECURITY-DURG.md`.
- **Sign-in:** local SVG CAPTCHA before the password (break-glass `durgctl captcha off
  --for`), per-address lockout after 5 failures for 10 min (`durgctl unlock`), DURG-FW
  password policy (12+, 3 of 4 classes, no name) with forced change of non-compliant
  passwords, optional compulsory 2FA (`DURG_REQUIRE_2FA`), setup token for the first
  administrator, 20-minute idle sign-out, SameSite=Strict, e-mailed sign-in links off.
- **Front end:** DURG-FW CSP and security headers, no server/PHP version, nginx rate
  limits (120/10 s, sign-in 12/min), allow-list (`durgctl allow`, `enforce on`),
  exemptions (`durgctl ratelimit exempt`), 25 MB body limit, PHP only via index.php,
  real client address only from the HTTPS proxy (Laravel no longer trusts private
  ranges, which let LAN clients forge their address).
- **TLS:** Caddy TLS 1.2/1.3 with ECDHE AES-GCM/ChaCha20 only; fixed 302 HTTP->HTTPS
  redirect (the offline kit followed the client's Host header with a 301).
- **Uploads/output:** logo/favicon magic-byte check, size and pixel limits, rebuilt as
  PNG (SVG refused); /storage sandboxed; restore size limit; toast messages escaped.
- **Surface:** device WebSocket endpoints, public hostname check/probe, in-app updater
  and sudo certificate installer off unless enabled.
- **Platform:** no-new-privileges everywhere; PHP roles without capabilities and
  read-only; Redis password; PHP hardening (allow_url_fopen, fix_pathinfo,
  upload_progress, disabled exec functions for web requests); optional PHP version floor;
  vulnerability reports in the image; SweetAlert2 version hidden.
- **Operations:** audit trail (`durgctl audit`), TLS syslog (`durgctl syslog`),
  egress lock (`durgctl egress on`), container integrity (`durgctl integrity`),
  `durgctl security-audit`, `scripts/durg-websec-test.sh`, signed offline bundles
  (`DURG_BUNDLE_SIGN_KEY`, pinned key on the air-gapped host).
- Upgrading from 2.3: `durg-setup.sh update` (or `install.sh --upgrade`) generates the
  Redis password and setup token and sets the 20-minute session; the stack is recreated
  on its new fixed network (172.31.250.0/24, `DURG_NET_SUBNET` to change).

## 2.3 — 2026-11-24 — looks like the DURG-FW kit .46 GUI
- **Palette and shapes** (`branding/tailwind.durg.js`): Tailwind `gray` becomes a
  navy-tinted DURG slate (light page `#F2F5FA`, dark theme `#0B1626`/`#112038`
  as on DURG-FW); controls 4 px, panels 6 px, flat navy-tinted shadows. Contrast
  is kept or improved for every grey pair the views use (BRAND.md).
- **Component styles** (`branding/durg-theme.css`): navy sidebar with tinted
  hover/open entries and the orange marker; orange underline and navy text on
  open tabs and on a firewall's menu bar; table headers tinted with navy small
  capitals and blue row hover; visible focus rings; page titles 22 px.
- **View edits** (`scripts/durg-fw-look.sh`, new, 27 anchored edits, run after
  `durg-fw-compat.sh` by the installer and the bundle builder):
  - sidebar defaults to DURG-FW navy (Settings > Customization still changes it;
    its "reset" returns to navy) and uses the DURG-FW glyphs;
  - a DURG-FW's menu bar uses DURG-FW's own names: Command Center, Appliance
    Management, Network Interfaces, Security Policies, Infrastructure Services,
    Secure Tunnels (VPN). One line from 1440 px, two centred lines below;
  - "›" breadcrumb separators, navy mobile header;
  - sign-in page = the DURG-FW login brand board
    (`branding/views/guest.blade.php`), installed only over the known v0.5.3
    layout; any other version is left alone with a warning.
- Material Design Icons licence shipped in `public/licenses/`.

## 2.2 — 2026-11-24 — aligned with DURG-FW kit .46 builds 26.7.4_106/_107
- **`durgctl enroll-import FILE.p7m...`** (online and air-gapped): decrypts DURG-FW
  kit .46 enrollment files (current or kept older keypair), checks the record
  (`durg-cms-enroll/1`, product DURG-FW, mgmt_url = tunnel address, unique tunnel
  address, dates, key format, certificate fingerprint) and writes
  `keys/<site_id>.txt` (0600), the site's `sites.csv` row, `pins.csv` and
  `wg-keys.csv` (for `durg-cms-peers.sh --keys`). Refuses files older than the
  last import for a site (`--force`), plaintext files (`--plaintext`, lab only);
  `--dry-run` checks only. Secrets are never printed; the decrypted record lives
  only in a 0700 temporary folder. Imports are logged in `enroll/imported.csv`.
- **One `sites.csv` for both kits.** The example is now the DURG-FW kit .46
  manifest (8 columns: `…,hostname,tunnel_ip,site_type`) and passes
  `durg-cms-enroll --manifest-check`. `durgctl sites` reads it (before, the extra
  columns were read as part of the expiry date and every row showed BAD-DATE)
  and still reads the old 5-column file, with a note.
- **Certificate pin check.** `durgctl sites` compares each firewall's key with
  `pins.csv`; a different key is reported as `PIN` and the API key is not sent.
- **Version baseline.** `baseline.txt` must hold the version the firewall shows.
  DURG-FW 26.7.4_107 was built with `DURG_PRODUCT_VERSION=4` and shows `4`; the
  example now says so (a `26.7.4_101` baseline marked every such site VERSION).
- `sites/pins.csv` and `sites/wg-keys.csv` added to `.gitignore` and `.dockerignore`.

## 2.1 — 2026-11-16 — enrollment keypair for DURG-FW kit .46
- **`durgctl enroll-keygen`** (online and air-gapped): creates the RSA-3072
  keypair DURG-FW kit .46 encrypts enrollment files to (`CMS_ENROLL_CERT`).
  `sites/enroll/cms-enroll.key` (0600, directory 0700) never leaves the host;
  `cms-enroll.crt` (CA:FALSE, keyEncipherment, 10 years) goes to the DURG-FW
  build host. `--show` prints the fingerprint; `--test` checks key/cert match and
  round-trips a record with the exact `openssl cms` commands DURG-FW uses;
  replacing needs `--force` and keeps the old pair in `sites/enroll/old-<date>/`.
  Uses the image's openssl when the host has none.
- Backups include the keypair (`enroll.tgz`); restores bring it back and keep a
  different keypair already present as `sites/enroll.pre-restore-<date>`.
- `sites/enroll` and `sites/enroll.*` added to `.gitignore` and `.dockerignore`.

## 2.0 — 2026-11-15 — aligned with DURG-FW kit .45

Built and checked against the real AdmixCentral source (`main` @ `c934fb3`, VERSION v0.5.3) and the OPNsense
26.7.4 ACL definitions that DURG-FW kit .45 is based on.

### DURG-FW compatibility (`scripts/durg-fw-compat.sh`, new)
- **Platform default.** DURG-FW's security headers remove the `Server` header,
  so upstream's OPNsense auto-detection never fired and new firewalls were saved
  as pfSense. OPNsense-based (shown as **DURG-FW**) is now the default.
- **No key generation from web credentials.** DURG-FW's login captcha blocks it
  and its least-privilege audit rejects administrator keys. The option is
  removed and the server refuses it with a clear message.
- **Setup page.** The web setup's "hostname" field rewrote `APP_URL` and the
  WebSocket settings (the cause of the earlier `test.cms` redirect) and broke
  live updates in containers. In DURG-CMS containers the address now belongs
  to the deployment and is changed with `durgctl url`.
- **Air-gap ready pages.** Fonts, SweetAlert2, Leaflet, Leaflet.heat and the
  platform icons are served locally; map tiles come from `DURG_MAP_TILE_URL`
  (empty = no base map). Leaflet is checked against upstream's SRI hashes.
- Real product name and version (`DURG-FW 26.7.4_101`) shown.

### Branding (`branding/`)
- DURG-FW kit .45 palette (#1A5FE0 / #5B9BFF / #0B2D5B, orange #FF8A00 for
  lines only), Inter font, orange accent line, new shield mark with orbit ring
  matching the DURG-FW boot art. WCAG AA contrast for all text pairs.

### Fleet management (`sites/`)
- `durg-cms-privileges.md/.csv`: least-privilege API group computed from the
  OPNsense 26.7.4 ACLs: monitor tier 6 privileges, manage tier 54; all 270
  endpoints DURG-CMS calls are covered without "All pages".
- `durgctl sites [--privileges]`: product and version against `baseline.txt`,
  API-user expiry warnings, fleet-CA verification, one read-only probe per
  privilege, and `durg-ratelimit` guidance when a site is unreachable.
- `durgctl fleet-ca <ca.pem>`: trust every DURG-FW certificate issued by one
  internal CA instead of uploading a certificate per firewall.
- Commissioning guide for kit .45 controls (`durg-ratelimit exempt/allow`,
  least-privilege audit, air-gap NTP, renamed menus).

### Installer
- No terminal setup wizard: the database is created on first start and the
  administrator in the browser at `/setup`.
- `install` can be re-run after a failure; `update` applies a newer kit to an
  existing install (source reset to upstream, patches re-applied, `.env`
  upgraded, data kept). Tested: an install made with kit 1.x upgrades to
  exactly the same source as a fresh 2.0 install.
- Removed `scripts/patch-echo.sh` (upstream already follows the page address).

## 1.x — 2026-09
Docker kit, Docker Desktop support on Rocky 9, air-gapped bundle, multi-site
pre-flight check, first branding pack.
