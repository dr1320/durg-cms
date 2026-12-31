# Test brief for DURG-CMS 3.3.0-rc2 (for a test agent such as Antigravity)

You test; you do not repair. Work on branch `phase-8-finish`. It contains all phases of 3.3.

## Second round (rc2)

Repeat every section; the packages in `composer.lock` were updated. These failed or could not run with rc1 (`8b15ad8`):

| # | Corrected |
|---|---|
| 1 | The check image takes gitleaks from its release. Pint's report is read again. 48 packages updated: `composer audit` must show none, or list what is left |
| 3.2 | New rules can be moved, also when rules have the same number or none. Then the plan may renumber several rules |
| 3.3 | Switching a NAT rule changes only the switch. Compare **every** field before and after, for a port forward, an outbound and a 1:1 rule; outbound had the same fault in rc1 |
| 3, pages | The dialog library is in the lab; tables on a phone; the second menu has a label |
| 5.1 | `.npmrc` is copied for `npm ci`. With it, 5.2 and 5.4 can run |

## Rules

- **Never contact a real firewall or a production DURG-CMS.** Use only the simulated units of `scripts/test-lab.sh`.
- Do not merge, push, tag, release, close pull requests or change repository settings. Do not change code or tests to make a check pass.
- Do not turn off a protection (approval, TLS pin, role check) to get further. A refusal is a result: write it down.
- Never write passwords or keys into the report. The lab makes its own throw-away password.
- Report a check that did not run as **NOT RUN** with the reason, never as passed.

## You need

Linux or WSL 2, Docker, PHP 8.4.1 or later with curl, sqlite and pcntl, composer, Node.js 22, python3, openssl, git, about 15 GB of disk.

## 1. Quality gate

    bash scripts/check.sh --docker
    bash scripts/check.sh --docker --php 8.4

Expected: exit code 0, no FAIL and no NOT RUN. Keep `check-report/report.md` of each run.

## 2. End-to-end tests

    bash scripts/test-lab.sh start
    bash scripts/test-lab.sh test

Expected: `all passed` (45 checks, 3 to 10 minutes). Logs are in the folder that `start` prints.

## 3. In the browser

The lab is still running; `start` printed the address and the password. Take a screenshot of each page, at 1280 and at 390 pixels
width, light and dark. Look for overlapping or cut text, untranslated keys, and errors in the browser console. A failed WebSocket connection is expected: the lab has no Reverb server.
The rule table on the firewall page scrolls sideways on a phone.

| # | As | Do | Expected |
|---|---|---|---|
| 3.1 | admin1 | lab-144-a: add an alias, edit it, delete it | A plan each time, the exact differences, "Applied and read back" |
| 3.2 | admin1 | lab-144-a: move and switch a rule | The plan changes only order numbers, or only the switch |
| 3.3 | admin1 | lab-144-a: add, switch and delete a port forward, an outbound and a 1:1 NAT rule | As 3.1 |
| 3.4 | admin1, admin2 | Bulk alias for lab-144-a and lab-144-b; admin2 rejects it | Nothing is sent; admin1 cannot override the rejection |
| 3.5 | admin1 | A second bulk alias, emergency override with a reason | It is pushed and listed under Changes for review |
| 3.6 | admin1 | Try to delete alias `durg_cms_block` on lab-143 after a block | Refused |
| 3.7 | groupadmin, operator, readonly | Open Changes, Exposure, Update campaigns, Maintenance | Only what the role allows; no error page |
| 3.8 | admin1 | Configuration history: "Read now" twice; approve a baseline; open a comparison | One version, no difference |
| 3.9 | admin1 | Add a maintenance window that ends before it starts | Refused with a clear message |
| 3.10 | admin1 | Update campaigns, Exposure, Block an address: send empty and wrong values | Clear messages, nothing sent (`test-lab.sh state`) |

Then `bash scripts/test-lab.sh stop`.

## 4. Vulnerability pack

Make a throw-away key as shown at the top of `scripts/durg-intelpack.sh`, then `fetch` and `sign`. Before you stop the lab, in
`$LAB_DIR/app`: `php artisan durg:intel key KEY.pub`, `php artisan durg:intel import PACK.tgz`, `php artisan durg:exposure`. Expected: imported,
and Exposure shows vulnerabilities for php85, openssl and curl. Change one byte of the pack and import again: refused.

## 5. Images, MySQL and upgrade (on a throw-away virtual machine)

1. `bash scripts/build-offline-bundle.sh 3.3.0-rc2` : ends without an error, the bundle is in `dist/`.
2. Install it with `install.sh` (see `README-OFFLINE.md` in the bundle). All containers become healthy and all migrations run on MySQL.
3. `bash scripts/scan-external.sh --strict`: no external address.
4. On a second machine install 3.2.0-rc13, create a user and a firewall entry, then upgrade to 3.3.0-rc2. Both are still there and you can log in.

## 6. Firewall kit (repository `durg-fw`, branch `kit-144-safe-apply`)

    php kit/tests/kit144.php
    shellcheck -s sh -S warning -e SC2034 kit/durg-cms-enroll.sh kit/durg-cms-peers.sh kit/durg-cms-gui/*.sh

Expected: `61 checks passed`, and nothing from ShellCheck.

## What you cannot test

The image of build 144, real firewalls, HA pairs, firmware updates and power loss. Mark them NOT RUN. A person tests them
with sections B to E of the test plan. The simulated units are not proof of how a real DURG-FW behaves.

## Report

Write `test-report-3.3.0-rc2.md`: commit, computer and versions; one table with every number above, PASS / FAIL / NOT RUN and
the evidence; for each FAIL the exact steps, expected, actual, the last 30 lines of the log and a screenshot. End with the counts.
