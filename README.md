# DURG-CMS

DURG-CMS is the central management console for **DURG-FW** firewalls: one web console for the status,
configuration backups, rules, aliases, VPN, services and diagnostics of every enrolled DURG-FW unit,
with groups, users and roles. It runs on a Linux host in Docker containers and needs no internet
access (air-gapped by design).

DURG-CMS is derived from AdmixCentral and redistributed with its authors' permission; see `NOTICE`.

## How it works

- **HTTPS only.** A Caddy proxy serves the console with a self-signed certificate made on the host
  (as the DURG-FW web GUI) or one issued by your organisation (`durgctl cert --import`). Port 80 only
  redirects to HTTPS. TLS 1.2/1.3 with the DURG-FW `intermediate` cipher policy.
- **Enrollment.** A DURG-FW unit makes an enrollment file on *System › DURG-CMS*, encrypted to this
  DURG-CMS's enrollment certificate. Uploading it (*Firewalls › Import enrollment file*, or
  `durgctl enroll-import`) adds the firewall with its API key, certificate key pin, privilege tier
  (`manage` or read-only `monitor`) and API-user expiry. Nobody sees or types the key.
- **Pinned connections.** DURG-CMS talks to each firewall over its REST API with the key of a dedicated
  `durg-cms` API user and checks the firewall's certificate key against the pin from enrollment.
- **Hardened containers.** Read-only PHP containers without Linux capabilities, Redis with a password,
  database and secrets generated at install, audit trail, `durgctl security-audit` and `integrity`.
- **Groups.** Firewalls belong to a group; the group pages are served under `/groups` (old
  `/companies` addresses redirect there). The per-firewall menu entry for interface groups
  reads "Interface Groups".
- **HA pairs.** Two firewalls in the same group can be linked as an HA pair on Status > CARP;
  the header of every page of a paired unit shows its role and CARP state, pair alerts are
  raised from the CARP state read every minute, a firmware push that includes both units
  runs the secondary first, and the secondary's synchronised pages carry a banner.
- **Security components.** The firewall dashboard shows intrusion detection, application
  detection, antivirus, AI assistant, file integrity, the web GUI certificate and disk,
  each with OK / Check / Attention / Off, from the security summary collected every
  5 minutes (last known values, with their age, when a unit is offline).

## Install and operate

| Task | Where |
|---|---|
| Install, upgrade, backup and restore on the air-gapped host | `offline/README-OFFLINE.md` (`install.sh`, `durgctl`) |
| Build the bundle from this source on the offline build host | `offline/README-OFFLINE-BUILD.md` (`build.sh <version>`) |
| Commission DURG-FW sites (enrollment, checks) | `sites/README.md` |
| Security settings and how they map to DURG-FW settings | `SECURITY-DURG.md` |
| Branding | `branding/BRAND.md` |
| Changes per release | `CHANGELOG-DURG.md` |

```bash
sudo ./install.sh --https 192.168.10.5        # from the extracted bundle: https://192.168.10.5
sudo durgctl status | logs | backup | cert | sites --privileges | security-audit
```

## Source layout

Laravel 12 application (`app/`, `resources/`, `routes/`, `database/`, `config/`), the security layer
(`security/`, applied and checked by `scripts/durg-security.sh`), branding (`branding/`), container
build (`docker/Dockerfile.offline`, `docker/Dockerfile.phpbase`, `docker/nginx`, `docker/php`), the
air-gapped runtime (`offline/`), and the site tools (`sites/`). Tests: `tests/` (PHPUnit).
