# DURG-CMS User Manual

**Version:** 3.2.0-rc13
**Compatible Firewalls:** DURG-FW 4.0.42 and 4.0.43

DURG-CMS is the central management console for **DURG-FW** firewalls. It provides a single HTTPS web console to monitor fleet health, manage configuration backups, configure rules/aliases/VPN/services, roll out firmware updates, archive security reports, and inspect audit trails across all enrolled DURG-FW units.

---

## Table of Contents

1. [Accessing the Console](#1-accessing-the-console)
2. [Dashboard & Fleet Overview](#2-dashboard--fleet-overview)
3. [Groups, Users & Roles](#3-groups-users--roles)
4. [Enrolling a DURG-FW Firewall](#4-enrolling-a-durg-fw-firewall)
5. [Firewall Security Dashboard & Components](#5-firewall-security-dashboard--components)
6. [High Availability (HA) Pairs](#6-high-availability-ha-pairs)
7. [Configuration Backups](#7-configuration-backups)
8. [Firmware Updates & Rollouts](#8-firmware-updates--rollouts)
9. [Alerts & Email Notifications](#9-alerts--email-notifications)
10. [Security Reports & Audit Trail](#10-security-reports--audit-trail)
11. [Routine CLI Commands (`durgctl`)](#11-routine-cli-commands-durgctl)
12. [Troubleshooting](#12-troubleshooting)

---

## 1. Accessing the Console

1. Open your browser and navigate to `https://<CMS-HOST-IP>/` (for example, `https://192.168.10.5/`).
   - Port `80` redirects automatically to HTTPS (`443`).
   - Connections use **TLS 1.2 / 1.3** with the DURG-FW `intermediate` cipher policy.
2. On first visit with a self-signed certificate, verify the certificate fingerprint provided by your administrator before accepting it. Organisations may replace it with a CA-issued certificate using `durgctl cert --import`.
3. Sign in with your operator email, password, and CAPTCHA challenge (if enabled).
4. After sign-in, you land on `/home` (Security Posture briefing) and can navigate to `/dashboard` (Fleet Overview).

> **Session & Password Policy:** Sessions expire after 20 minutes of inactivity by default (`SameSite=strict`). Repeated failed sign-ins trigger automatic account lockout (operators can unlock an account with `durgctl` or `php artisan durg:unlock`).

---

## 2. Dashboard & Fleet Overview

![DURG-CMS Fleet Overview](screenshots/fleet-overview-light.jpg)
*Illustrative UI preview — Fleet Overview (light theme).*

The **Fleet Overview** (`/dashboard`) summarizes every enrolled unit:
- **KPI Cards:** Total enrolled firewalls, currently online units, healthy HA pairs, and active alerts.
- **Fleet Table:** Displays each unit's hostname, group, DURG-FW version, HA role / CARP state, security component badges (`IDS`, `App`, `AV`, `AI`, `FIM`, `Cert`, `Disk`), and online/attention status.
- **Theme Toggle:** Switch between light and dark themes from the top bar.

---

## 3. Groups, Users & Roles

- **Groups (`/groups`):** Firewalls are organised into logical groups (e.g., *Headquarters*, *Data Center*, *Branch Offices*). Legacy `/companies` URLs redirect to `/groups`.
- **Per-firewall Interface Groups:** Inside an individual firewall's menu, network interface groups are labelled **Interface Groups**.
- **Privilege Tiers:** Each enrolled firewall uses a dedicated `durg-cms` API user with one of two tiers (see [`durg-cms-privileges.md`](durg-cms-privileges.md)):
  - **`manage`:** Full read/write management (rules, aliases, VPN, backups, firmware, HA CARP switching).
  - **`monitor`:** Read-only monitoring and diagnostics.

---

## 4. Enrolling a DURG-FW Firewall

![DURG-CMS Import Enrollment File](screenshots/enrollment-wizard.jpg)
*Illustrative UI preview — Zero-copy encrypted enrollment.*

DURG-CMS uses **zero-copy encrypted enrollment** so API keys are never typed or displayed in the browser:

1. On the **DURG-FW** web GUI, go to **System › DURG-CMS** and generate an enrollment file encrypted to this DURG-CMS instance's enrollment certificate.
2. In **DURG-CMS**, navigate to **Firewalls › Import enrollment file**.
3. Upload the enrollment file (`.durg`). Alternatively, import it via CLI:
   ```bash
   sudo durgctl enroll-import /path/to/FW-BR-02-enroll.durg
   ```
4. Review the extracted metadata:
   - Hostname and management IP address
   - Privilege tier (`manage` or `monitor`)
   - **SHA-256 certificate key pin** (verified automatically on every subsequent API call)
   - API user expiry date
5. Select the target **Group** and click **Enroll Firewall**.

> **Renewal Safety (rc11+):** Enrollment renewals refuse address-changing updates to prevent hijacking an existing unit entry.

---

## 5. Firewall Security Dashboard & Components

![DURG-CMS Firewall Security Dashboard and HA Pair](screenshots/firewall-ha-dark.jpg)
*Illustrative UI preview — Firewall Security Dashboard & HA Pair (dark theme).*

Every enrolled firewall collects a security summary every **5 minutes** across 7 components, each reported as `OK`, `Check`, `Attention`, or `Off`:

| Component | What It Monitors |
|---|---|
| **Intrusion Detection** | Engine state, rule freshness, and high-severity events |
| **Application Detection** | Classification engine status and signature updates |
| **Antivirus** | Scanner health, signature age, and detections |
| **AI Assistant** | Functional model status (`DURG AI language model`) and rule-assistant accuracy |
| **File Integrity** | Periodic integrity check status and changed file count |
| **Web GUI Certificate** | Expiry window and pinned certificate verification |
| **Disk Usage** | Filesystem utilisation thresholds |

When a unit goes **offline**, the dashboard preserves the **last known values** together with their age so operators never lose historical context.

---

## 6. High Availability (HA) Pairs

Two firewalls in the same group can be linked as an **HA Pair** from **Status › CARP**:

- **Header Badge:** Every page of a paired unit displays its role (`Primary` / `Secondary`) and live CARP state (`MASTER` / `BACKUP`).
- **Pair Alerts:** Evaluated every minute from the polled CARP state — detects split-brain, missing master, unexpected failover, lowered priority, and maintenance mode.
- **CARP Switching:** Switching CARP state from DURG-CMS requires explicit confirmation and writes an audit trail entry.
- **Secondary Banner:** Synchronised pages on the Secondary unit display a banner reminding operators to make configuration changes on the Primary.
- **HA Sync Security:** The HA sync password is never transmitted to the browser.

---

## 7. Configuration Backups

- **Configuration history** (firewall menu *Appliance Management*, global administrators): every version of a firewall's configuration, encrypted. *Read now* fetches the current one, *Changes* shows what differs from the version before, *Download* gives the complete file with its passwords and keys and is audited.
- **Approved baseline and drift:** press *Approve as baseline* on the version you have checked and write down why it is correct. DURG-CMS then reads the unit every night and raises an alert when it differs. After a planned change, approve the new version.
- **Changes** (sidebar): adding, editing, switching or deleting an alias, a firewall rule or a NAT rule makes a *change plan*. Nothing is sent yet. The plan shows the exact differences; *Push* sends them, applies them once and reads the firewall back. A plan is valid for 24 hours and becomes *stale* when somebody changed these settings on the firewall in the meantime.
- **Automatic return:** a firewall of build 144 or later takes a pushed change back by itself when DURG-CMS cannot reach it afterwards (5 minutes). The plan then shows *rolled back*. Do not edit rules on the firewall itself during this time: they would go back too.
- **Second person:** a plan for several firewalls, or one that may affect the management connection, needs the approval of another administrator, and the exact phrase shown for several firewalls. When nobody else is available, a global administrator can use *Emergency override* with a written reason; it stays listed under *Changes* until it is reviewed.
- **Protected:** the alias `durg_cms`, the IP block list, the management tunnel and the management address cannot be cut off with a plan.
- **Maintenance windows** (sidebar, administrators): choose a firewall, a group or the fleet, the hours and a reason. Alert mails are held during the window and sent afterwards for what is still open.
- **VPN connections that must be up:** select them at the end of a firewall's alerts page. Only these raise a "VPN down" alert.
- **Capabilities** (sidebar for the fleet, firewall menu for one unit): what DURG-CMS can do with each unit, and why not. Add a release to *Tested releases* after testing it on a lab unit. *Refuse untested changes* then protects all other units; it is off until you switch it on.
- **Backup Encryption:** Manual system backup archives require an encryption password of at least **12 characters**.
- **Size Optimization:** Host backups exclude multi-GB firmware update packs to keep archives fast and compact.
- **Restore Limits:** Uploaded restore archives are validated for size and format before application.

---

## 8. Firmware Updates & Rollouts

![DURG-CMS Alerts and Pair-Ordered Firmware Update](screenshots/alerts-firmware.jpg)
*Illustrative UI preview — Pair-ordered firmware rollout & alerts.*

- **Update campaigns** (*Updates › Update campaigns*): put each firewall into the ring *canary*, *pilot* or *production*, both members of an HA pair into the same one. Start a ring, wait until all its firewalls are healthy, let another administrator approve the next one and start it. When an update fails the campaign stops; repair the unit and start the ring again. The firmware page itself pushes only to lab units (marked on the *Capabilities* page).
- **Baseline Check:** Compares each unit's bare product version (e.g., `4.0.43`).
- **HA-Safe Push Order:** When a firmware push includes both units of an HA pair, DURG-CMS automatically upgrades the **Secondary (`BACKUP`) unit first**, waits for healthy confirmation after reboot, and then upgrades the **Primary (`MASTER`) unit**.
- **Low-Memory Worker Safe:** Firmware packages are streamed in small chunks (8 pieces per step with garbage collection) so workers never exhaust `/tmp`.
- **Reinstall Verification:** A reinstall is marked complete only after the unit explicitly reports the installed version post-reboot.

---

## 9. Alerts & Email Notifications

- Alerts are categorized by severity (`critical`, `high`, `warning`, `info`) with evidence lines and recommended remediation advice.
- **Offline Alerting:** A unit-offline alert is counted from the first failed status poll and triggers once unreachable for **5 minutes**.
- **Alert Acknowledgement:** If an alert worsens in severity (e.g., `warning` → `high`), any prior acknowledgement is automatically cleared.
- **Alert Mail Dispatch:** Alert emails are processed every minute using the configured mail server settings.

---

## 10. Security Reports & Audit Trail

- **Security Reports:** DURG-CMS periodically collects and archives Security reports generated by enrolled DURG-FW units, storing SHA-256 fingerprints for verification.
- **Exposure** (sidebar, administrators): what each firewall offers to the outside, 0 (nothing found) to 100, with the reason and remedy of every point.
- **Known vulnerabilities:** on a computer with Internet access run `durg-intelpack.sh fetch DIR`, sign it where the key is with `durg-intelpack.sh sign DIR KEY PACK.tgz`, then import it on the DURG-CMS host with `durgctl intel-import PACK.tgz`. Install the public key once before with `durgctl intel-key FILE.pub`. Repeat about once a month.
- **Emergency block:** *Exposure › Block an address* blocks one address on a whole group or the fleet at once. Another administrator reviews it afterwards under *Changes*.
- **Audit Trail:** All operator logins, enrollment actions, CARP switches, backup/restore operations, and configuration changes are recorded in the tamper-evident audit log.

---

## 11. Routine CLI Commands (`durgctl`)

Run on the DURG-CMS Linux host as `root` (or with `sudo`):

| Command | Description |
|---|---|
| `sudo durgctl status` | Check container and service health |
| `sudo durgctl logs` | Tail application and proxy logs |
| `sudo durgctl backup` | Create a host backup (excludes firmware packs) |
| `sudo durgctl cert --import` | Import an organisation TLS certificate |
| `sudo durgctl enroll-import <file>` | Enroll a DURG-FW unit from an encrypted `.durg` file |
| `sudo durgctl sites --privileges` | Audit API privilege tiers across enrolled sites |
| `sudo durgctl security-audit` | Run the built-in security posture audit |

---

## 12. Troubleshooting

- **Unit shows offline alert unexpectedly:** Verify network reachability, firewall management interface status, and that the enrolled certificate pin still matches the firewall's Web GUI certificate.
- **Alert emails not sending:** Check SMTP settings and confirm the mail server is reachable from the DURG-CMS host; verify the worker/scheduler container is running (`sudo durgctl status`).
- **Locked out of console:** Use `durgctl` on the host to unlock the account (`php artisan durg:unlock <email>`).
- **Further Reading:** See [`OPERATIONS-MANUAL.md`](OPERATIONS-MANUAL.md) for deployment/hardening and [`SECURITY-DURG.md`](../SECURITY-DURG.md) for security controls.
