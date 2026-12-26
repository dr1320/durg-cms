# DURG-CMS 3.2.0-rc13 — acceptance test record

Sources: `results-rc13-rerun.json` (re-run on rc13, 13 December 2026;
RC11-01..08 and RC12-01..08); previous run `results-rc11.json` and
`results-rc12.json` (12 December 2026) in
`DURG-CMS-3.2.0-rc12-TEST-RECORD.md`; `src/rc13-delivery-hashes.txt`
(bundle tar, source tar, key fingerprint);
`src/rc13-data/AUDIT-php-rc12-before-fix.txt` and
`src/rc13-data/AUDIT-php-rc13.txt` (dependency audit before/after);
`src/CHANGELOG-DURG.md` (rc13 entry).

## Environment

- Lab installation of DURG-CMS upgraded rc12 -> rc13 on 13 December 2026:
  backup taken first, integrity clean, migrations unchanged. (No backup
  file name for the rc13 upgrade is in the supplied sources.)
- Bundle `durg-cms-offline-3.2.0-rc13-amd64.tar`, SHA-256
  `a578c5e32215e5bc00028c5534e7b420c7aa6604cb241967f1fae1f4bc79d630`
  (in its `.sha256` file; built with the offline store and signed with the
  bundle key, fingerprint SHA-256 of the DER public key
  `26792e47a448f67737fc27fd2627736db8aa88f19a6f9c40a0b5399f82b73ee7`;
  the inner SHA256SUMS signature verifies). Source store
  `durg-cms-offline-src-3.2.0-rc13.tar`, SHA-256
  `774ea694f584137be78faad469431bc59ae281c96e444fbc7a002832e37e9115`.
- rc13 is rc12 plus a PHP dependency security update only (commit
  `9ec9c5f` on branch `durg-cms-3.2`; no code change); see Dependency
  audit before/after below.
- HA pair #6 `durg-ha-a` / #7 `durg-ha-b` in the lab (the pair linked in
  the previous run). RC12-08 also rendered the dashboard of unit #1
  (offline, last known values).
- RC11-08 used the lab mail server (STARTTLS, lab CA, login); alert
  e-mail was switched on for the test and off again afterwards (the RC11-08
  steps in `results-rc13-rerun.json` end with switching alert e-mail off).

## Counts

| Run | Tests | PASS | FAIL | Recorded run |
|---|---|---|---|---|
| rc13 re-run of the rc11 cases | RC11-01..08 (8) | 8 | 0 | 2026-12-13, cases timestamped 13:01–13:47 (RC11-08 re-run completed 13:47) |
| rc13 re-run of the rc12 cases | RC12-01..08 (8) | 8 | 0 | 2026-12-13 13:23–13:38 |
| Total (rc13) | 16 | 16 | 0 | — |
| Previous run on rc12 (for context) | RC11-01..08 and RC12-01..08 (16) | 16 | 0 | 2026-12-12, see rc12 test record |

Note on RC11-08 (first rc13 run): the first rc13 run failed because the
lab mail server was not running (test setup; alert raised at 6.7 min and
resolved, mail not possible). Re-run with the lab mail server: PASS. The
`results-rc13-rerun.json` file holds the passing re-run; its RC11-08
actual values are used in the table below (alert open after 6.7 min,
mailed after 7.2 min, mail received at 7.1 min, resolved 1.0 min after
power-on).

## rc11 cases (re-run on rc13)

| Id | Title | Objective | Expected | Actual | Result |
|---|---|---|---|---|---|
| RC11-01 | Groups under /groups (old addresses redirect), "Interface Groups", Status dashboard tiles | Owner decision: Company is called Group; pages under /groups, old /companies addresses redirect; the per-firewall interface-group menu reads "Interface Groups"; the Services and VPN tiles of the Status dashboard open their pages. | 301 to /groups and /groups/1; /groups 200; "Interface Groups" in the menu; tiles link to status/services and vpn/ipsec. | /companies and /companies/1: 301 to https://localhost/groups and https://localhost/groups/1; /groups: 200 with the groups heading; interface-groups label present; both status tiles present. | PASS |
| RC11-02 | CARP page shows which firewall holds the shared addresses | rc10 listed only the configured addresses, so primary and standby looked the same. | #6 "holds the shared addresses" (MASTER), #7 "is the standby" (BACKUP), matching the units. | Units A "2 0 0" and B "0 2 0"; #6 banner present (MASTER on all 2, demotion 0, maintenance off, CARP enabled); #7 banner present (BACKUP on all 2, demotion 0, maintenance off, CARP enabled). | PASS |
| RC11-03 | CARP maintenance mode from DURG-CMS reaches the firewall (confirmation, audit trail) | rc10 reported "CARP status updated" without sending anything. rc11 sends the change, reads it back, asks for confirmation in the page and writes carp.change to the audit trail. | #6 BACKUP and #7 MASTER after "on"; #6 MASTER again after "off"; audit entry carp.change with before/after; repeat says "Nothing changed"; the page carries the confirmation function. | On: "CARP updated on the firewall (now BACKUP)", units A "0 2 240" / B "2 0 0" in 0.3 s. Off: units A "2 0 0" / B "0 2 0" in 3.2 s. Repeat: "Nothing changed: CARP is already in this state." Audit carp.change with from/to (maintenance false→true, then true→false) for firewall 6. Confirmation function present in the page. | PASS |
| RC11-04 | High Availability Sync page never contains the peer password | The firewall API returns the XMLRPC password (here the peer's root password) in clear text; rc10 wrote it into the page for administrators. | Password set on the unit; not in the HTML; placeholder "leave empty to keep it". | HTTP 200; password set on the unit: true; password in HTML: false; keep-placeholder present: true. | PASS |
| RC11-05 | Saving the HA page with an empty password field keeps the stored password; sync still works | rc11 never sends the password to the browser, so an empty field must mean "keep it". | Saved; password unchanged; "Filter sync successfully completed". | Flash "High Availability settings saved successfully."; password kept: true; log: filter sync successfully completed with the peer. | PASS |
| RC11-06 | Enrollment refuses a renewal that names another management address unless confirmed | In the lab a second factory-fresh unit (same default site name) silently took over the first unit's record. | Without: refused, naming both addresses and what to do; with: renewed; record unchanged after the rollback. | Without confirmation: refused, naming https://192.168.100.51 → https://192.168.100.99 and the two options (own site name for a different firewall, or confirm a move). With confirmation: renewed https://192.168.100.99. After rollback: https://192.168.100.51. | PASS |
| RC11-07 | No page shows "Company" any more; every page renders | Owner decision: "Group" instead of "Company" in everything users see. | All pages 200/301/302; no visible "company". | 170 pages rendered; 0 not-ok; no page with "company" in visible text. | PASS |
| RC11-08 | Unit-offline alert after 5 minutes, mailed at once, resolved when the unit is back | Owner decision: critical alert after 5 minutes unreachable (rule runs every 5 minutes), e-mailed like other critical alerts; "back online" resolves it. Lab: DURG-CMS mails through the lab mail server (STARTTLS, certificate from the lab CA, login) on the laptop; alert e-mail on for the test. | Critical "Unit offline" about 5–7 min after power-off, mailed within 2 min (received by the mail server); resolved within a few minutes after power-on. | Passing re-run: alert open after 6.7 min (critical, "no answer for 5 min"), mailed after 7.2 min, mail received at 7.1 min (006.eml), resolved 1.0 min after power-on. First rc13 run failed only because the lab mail server was not running (see note above). | PASS |

## rc12 cases (re-run on rc13)

| Id | Title | Objective | Expected | Actual | Result |
|---|---|---|---|---|---|
| RC12-01 | Link two firewalls as an HA pair (audited) | rc12: Status > CARP links a firewall with its partner (primary/secondary, same group); the primary's sync items are read. | Both records point at each other with opposite roles; sync items read from the primary; audit entry ha.pair. | Flash "HA pair saved: durg-ha-a is primary, durg-ha-b the partner. DURG-CMS now watches the pair every minute." Records: #6 ha_peer_id 7, ha_role primary, sync items "aliases,categories,rules,nat,virtualip"; #7 ha_peer_id 6, ha_role secondary, same items. Audit ha.pair for firewall 6. | PASS |
| RC12-02 | DURG-CMS reads the CARP state of both units every minute; header shows role and state | rc12: the status poll reads the CARP state of paired units; every page header shows "HA primary\|secondary · MASTER\|BACKUP". | #6 MASTER, #7 BACKUP, state younger than 3 min, no HA alert; headers "HA primary · MASTER" / "HA secondary · BACKUP". | CARP cache 23 s old for both units: #6 MASTER demotion 0, #7 BACKUP demotion 0, maintenance off on both, demoted_since null on both; open HA alerts: none. | PASS |
| RC12-03 | Banner on the secondary's synchronised pages | rc12: pages whose settings the primary synchronises carry a banner on the secondary (changes are overwritten). | Banner on #7 Aliases only. | Banner on #7 Aliases: true; on #6 Aliases: false; on #7 Status: false. Banner text names the primary durg-ha-a and says changes made on the secondary are overwritten at its next synchronisation. | PASS |
| RC12-04 | Planned maintenance: warnings, resolved when it ends | rc12: the secondary holding the addresses while the primary is in maintenance is a warning, not an outage. | ha_failover/warning and ha_maintenance/warning within 4 min; none open within 5 min after maintenance off. | On: after 0.7 min, "A:ha_maintenance/warning CARP maintenance mode is on" and "A:ha_failover/warning HA pair: durg-ha-b (secondary) holds the shared addresses". Off: no open HA alert 1.0 min later. | PASS |
| RC12-05 | Lowered CARP priority (K13) raises an alert after 5 minutes | rc12: a unit whose CARP priority stays lowered without maintenance mode (e.g. a pfsync bulk update that never completed, K13) is reported after 5 minutes. Simulated on the standby with the demotion sysctl. | B:ha_demoted/high after 5–7 min; resolved within 5 min after the priority is restored; no pair alert. | Demotion set to 240 on #7; alert after 7.2 min: "B:ha_demoted/high CARP priority lowered for 5 min"; resolved 0.7 min after the demotion was cleared. | PASS |
| RC12-06 | Primary fails: failover alert; resolved when the primary takes the addresses back | rc12: the secondary holding the shared addresses without a planned maintenance is a high alert. | A:ha_failover/high within 3 min ("does not answer"); traffic flows through #7; resolved after #6 is MASTER again (if #6 stays demoted - K13 - DURG-CMS raises A:ha_demoted instead, which also counts as correct reporting). | Failover alert after 3.1 min: "A:ha_failover/high HA pair: durg-ha-b (secondary) holds the shared addresses"; LAN client HTTP 200; failover alert resolved 1.0 min after power-on; no HA alert open afterwards. | PASS |
| RC12-07 | Firmware push to a pair runs in order: the secondary first | rc12: the primary's push waits for the secondary to run the update and be a healthy standby; if the secondary fails, the primary is not touched. Tested with a fake queue and a pack without a file (nothing is sent). | Waits while uploading; starts when installed and the secondary is standby; not started when the secondary failed. | While the secondary update is uploading: primary push "queued", waiting for the secondary (HA pair order). Secondary push failed ("The pack file is missing on DURG-CMS"), wait cleared. Second primary push with the secondary failed: not started — "the update of the secondary durg-ha-b did not succeed. Check the pair before updating the primary (it still holds the shared addresses)." | PASS |
| RC12-08 | Firewall dashboard: Security components instead of the blank Packages list | Owner request: the Packages section was blank and would have shown package names. | Section "Security components" with intrusion detection, antivirus, AI assistant, file integrity, certificate, disk. | #1 offline since 23 hours ago, last known values: intrusion detection detect (profile standard, signatures 2026-12-12) OK, application detection on (15 detections) OK, antivirus running (web proxy scanning, signatures 2026-12-03) Check, AI assistant on (98 %, 16 findings) OK, file integrity Attention (73 system files changed), certificate OK (388 more days), disk OK (20 % used). #6 as reported 12 seconds ago: intrusion detection Off, application detection Off, antivirus Off, AI assistant Off, file integrity unchanged OK, certificate OK (396 more days), disk OK (20 % used). Installed-software pointer to System > Plugins & Packages shown on both. | PASS |

Note on the RC12-02 objective cell: the JSON objective contains the page-header
pattern with a `|` character; it is escaped above so the table stays intact.

## Dependency audit before/after (rc12 -> rc13)

- Before (rc12): `composer audit --no-dev --locked` found 33 published
  security advisories in 7 packages (8 high, 21 medium, 4 low), all
  reported after the 3.1.0 audit
  (`src/rc13-data/AUDIT-php-rc12-before-fix.txt`): laravel/framework 12,
  spomky-labs/pki-framework 12, league/commonmark 3, guzzlehttp/guzzle 2,
  nesbot/carbon 2, spomky-labs/cbor-php 1, web-auth/webauthn-lib 1.
- Fix in rc13 (within major versions; 36 packages updated in all, mostly
  Symfony patch releases, and one new dependency,
  spomky-labs/aes-key-wrap):

  | Package | rc12 | rc13 |
  |---|---|---|
  | laravel/framework | 12.73.0 | 12.77.0 |
  | spomky-labs/pki-framework | 1.6.3 | 1.6.4 |
  | spomky-labs/cbor-php | 3.4.2 | 3.5.0 |
  | guzzlehttp/guzzle | 7.17.0 | 7.18.0 |
  | league/commonmark | 2.10.7 | 2.10.12 |
  | nesbot/carbon | 3.15.1 | 3.15.2 |
  | web-auth/webauthn-lib | 5.3.17 | 5.3.19 |

- After (rc13): `composer audit`: no security vulnerability advisories
  found (`src/rc13-data/AUDIT-php-rc13.txt`: "No security vulnerability
  advisories found."). `npm audit` on rc13: 0 vulnerabilities (lock file
  unchanged; `src/rc13-data/AUDIT-npm.txt`: "found 0 vulnerabilities").
  rc13 changes no code and the migrations are unchanged, so the rc13
  acceptance re-run above is the regression evidence for the dependency
  update.

## Open observations

- RC11-08 first rc13 run: failed because the lab mail server was not
  running (test setup, not the product: the alert was raised at 6.7 min
  and resolved, but mail was not possible). Re-run with the lab mail
  server: PASS, with the values in the RC11-08 row above. The JSON file
  holds the passing re-run only.
- RC11-03 evidence (also in this rc13 run): on the "leave maintenance"
  step the flash text and the audit `roles_after` read BACKUP, while the
  units read #6 MASTER / #7 BACKUP seconds later in the same evidence.
  Open observation: flash/audit timing or wording.
- Several `actual` fields in `results-rc13-rerun.json` are cut off
  mid-text in the source (RC11-03, RC12-01, RC12-03, RC12-08); the cells
  above summarise `actual` together with the fuller `evidence` field.
- Previous run (rc12, 12 December 2026) observations carried for context:
  RC12-02 had one empty CARP-cache read on the first run, not explained
  and not reproduced in 3 reruns; RC12-02/03 failed once on the test's
  page-text filter, not on the product; RC11-03 failed once under K13
  (standby stayed demoted after a hard power-off). None of these is
  recorded in the rc13 re-run results, which are PASS throughout.
- RC12-07 on rc13, as on rc12, tested the push order with a fake queue
  only; nothing was sent to a unit and the pack file was missing
  (`results-rc13-rerun.json`). The live pair-ordered push record remains
  TR-143-01 case HA-UPD-143 PASS (12 Dec 2026, real pack
  3,818,271,232 bytes; secondary #7 first, primary #6 waited; both ended
  on 4.0.43, primary MASTER, pfsync in sync; VIP outage not measured),
  recorded in the rc12 test record and the rc13 release note.
