<div align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="branding/logo-full-dark.svg" />
    <source media="(prefers-color-scheme: light)" srcset="branding/logo-full.svg" />
    <img alt="DURG-CMS" src="branding/logo-full.svg" width="380" />
  </picture>

  <p><strong>Central Management Console for DURG-FW Firewalls</strong></p>

  <p>
    <a href="https://github.com/dr1320/durg-cms/actions/workflows/ci.yml"><img alt="CI" src="https://github.com/dr1320/durg-cms/actions/workflows/ci.yml/badge.svg" /></a>
    <a href="https://github.com/dr1320/durg-cms/releases"><img alt="Latest Release" src="https://img.shields.io/github/v/release/dr1320/durg-cms?include_prereleases&label=release" /></a>
    <img alt="Laravel 12" src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" />
    <img alt="PHP 8.4.1+" src="https://img.shields.io/badge/PHP-8.4.1%2B-777BB4?logo=php&logoColor=white" />
    <img alt="Air-Gapped Ready" src="https://img.shields.io/badge/Deployment-Air--Gapped-0B2D5B" />
  </p>
</div>

DURG-CMS is the central management console for **DURG-FW** firewalls: one web console for the status,
configuration backups, rules, aliases, VPN, services, firmware updates, security reports and diagnostics
of every enrolled DURG-FW unit, with groups, users and roles. It runs on a Linux host in hardened Docker
containers and needs no internet access (**air-gapped by design**).

Compatible firewall releases: **DURG-FW 4.0.42 and 4.0.43**.

---

## Screenshots & Visual Preview

> **Note:** The two dashboard views below are illustrative UI previews reflecting the DURG-CMS design system and features. The brand pack image is rendered directly from [`branding/preview.png`](branding/preview.png).

### Fleet Overview (Light Theme)
![DURG-CMS Fleet Overview](docs/screenshots/fleet-overview-light.jpg)

### Firewall Security Dashboard & HA Pair (Dark Theme)
![DURG-CMS Firewall Security Dashboard and HA Pair](docs/screenshots/firewall-ha-dark.jpg)

### Zero-Copy Encrypted Enrollment
![DURG-CMS Import Firewall Enrollment File](docs/screenshots/enrollment-wizard.jpg)

### Alerts & Pair-Ordered Firmware Update
![DURG-CMS Alerts and Pair-Ordered Firmware Update](docs/screenshots/alerts-firmware.jpg)

---

## Architecture

```mermaid
flowchart LR
    Admin["Operator Browser"] -->|"HTTPS (TLS 1.2/1.3)"| Caddy["Caddy Proxy<br/>(Port 443)"]
    Caddy -->|"Internal HTTP"| Nginx["Nginx Web Front End"]
    Nginx -->|"FastCGI"| App["PHP-FPM App<br/>(Read-only Container)"]
    App --> MySQL["MySQL 8.4"]
    App --> Redis["Redis 7<br/>(Password Protected)"]
    App --> Worker["Queue Worker & Scheduler"]
    Worker -->|"Pinned REST API + Cert Pin"| FW1["DURG-FW Primary<br/>(CARP MASTER)"]
    Worker -->|"Pinned REST API + Cert Pin"| FW2["DURG-FW Secondary<br/>(CARP BACKUP)"]
    FW1 <-->|"HA Heartbeat & Sync"| FW2
```

---

## How It Works

- **HTTPS only.** A Caddy proxy serves the console with a self-signed certificate made on the host
  (matching the DURG-FW web GUI) or one issued by your organisation (`durgctl cert --import`). Port 80 only
  redirects to HTTPS. TLS 1.2/1.3 with the DURG-FW `intermediate` cipher policy.
- **Zero-copy Enrollment.** A DURG-FW unit generates an enrollment file on *System › DURG-CMS*, encrypted
  to this DURG-CMS's enrollment certificate. Uploading it (*Firewalls › Import enrollment file*, or
  `durgctl enroll-import`) adds the firewall with its API key, certificate key pin, privilege tier
  (`manage` or read-only `monitor`) and API-user expiry. Nobody sees or types the key.
- **Pinned Connections.** DURG-CMS talks to each firewall over its REST API with the key of a dedicated
  `durg-cms` API user and verifies the firewall's certificate key against the pin from enrollment.
- **Hardened Containers.** Read-only PHP containers without Linux capabilities, Redis with a password,
  database and secrets generated at install, audit trail, `durgctl security-audit` and `integrity`.
- **Groups.** Firewalls belong to a group; the group pages are served under `/groups` (legacy
  `/companies` addresses redirect there). The per-firewall menu entry for interface groups reads
  "Interface Groups".
- **HA Pairs.** Two firewalls in the same group can be linked as an HA pair on *Status › CARP*; the header
  of every page of a paired unit shows its role and CARP state, pair alerts are raised from the CARP state
  read every minute, a firmware push covering both units upgrades the secondary first, and the secondary's
  synchronised pages carry a banner.
- **Security Components.** The firewall dashboard shows intrusion detection, application detection,
  antivirus, AI assistant, file integrity, the web GUI certificate and disk — each with
  `OK` / `Check` / `Attention` / `Off` — from the security summary collected every 5 minutes (showing
  last known values with their age when a unit is offline).

---

## Install & Operate

```bash
sudo ./install.sh --https 192.168.10.5        # from the extracted bundle: https://192.168.10.5
sudo durgctl status | logs | backup | cert | sites --privileges | security-audit
```

### Documentation

| Document | Purpose |
|---|---|
| [`docs/USER-MANUAL.md`](docs/USER-MANUAL.md) | Operator & administrator user manual with UI walkthrough and screenshots |
| [`docs/DEVELOPER-MANUAL.md`](docs/DEVELOPER-MANUAL.md) | Architecture, code layout, testing, security layer, offline builds & CI/CD |
| [`docs/OPERATIONS-MANUAL.md`](docs/OPERATIONS-MANUAL.md) | Air-gapped Linux installation, TLS certs, backups, auditing & EAL4 references |
| [`offline/README-OFFLINE.md`](offline/README-OFFLINE.md) | Install, upgrade, backup and restore on the air-gapped host (`install.sh`, `durgctl`) |
| [`offline/README-OFFLINE-BUILD.md`](offline/README-OFFLINE-BUILD.md) | Build the offline bundle on an air-gapped build host (`build.sh <version>`) |
| [`sites/README.md`](sites/README.md) | Commission DURG-FW sites (enrollment, checks) |
| [`SECURITY-DURG.md`](SECURITY-DURG.md) | Security settings and how they map to DURG-FW settings |
| [`docs/durg-cms-privileges.md`](docs/durg-cms-privileges.md) | API user privilege matrix (`manage` vs `monitor`) |
| [`docs/TEST-RECORD-3.2.0-rc13.md`](docs/TEST-RECORD-3.2.0-rc13.md) | Acceptance test record for `3.2.0-rc13` (16/16 PASS) |
| [`docs/RELEASE-NOTE-3.2.0-rc13.txt`](docs/RELEASE-NOTE-3.2.0-rc13.txt) | Release notes for `3.2.0-rc13` |
| [`docs/AUDIT-php-rc13.txt`](docs/AUDIT-php-rc13.txt) | Composer security audit for `3.2.0-rc13` (no advisories) |
| [`branding/BRAND.md`](branding/BRAND.md) | Brand guidelines, logo assets and theme tokens |
| [`CHANGELOG-DURG.md`](CHANGELOG-DURG.md) | Detailed change log per release |

---

## Testing & Verification

### Local Development
```bash
composer install
npm ci && npm run build
cp .env.example .env && php artisan key:generate
php artisan test
composer audit --locked
bash scripts/durg-security.sh --dry-run
```

### Continuous Integration (GitHub Actions)
Every push and pull request targeting `main` runs [`.github/workflows/ci.yml`](.github/workflows/ci.yml) on **PHP 8.4 & 8.5**:
1. `composer validate --strict` and dependency install
2. Node.js 22 `npm ci && npm run build` (Vite production build)
3. PHP syntax linting (`php -l`) across `app/`, `config/`, `database/`, `routes/`, `security/`, and `tests/`
4. Full PHPUnit test suite (`php artisan test`)
5. Composer dependency vulnerability scan (`composer audit --locked`)
6. Shell script syntax checks (`bash -n`) and `scripts/durg-security.sh --dry-run`

---

## Automated Releases & Packaging

Pushing a version tag (`v*`, e.g. `v3.2.0-rc13` or `v3.2.0`) — or manually dispatching [`.github/workflows/release.yml`](.github/workflows/release.yml) — automatically:
1. Installs dependencies, builds frontend assets, runs PHPUnit tests, and verifies `composer audit --locked`.
2. Builds release packages:
   - `durg-cms-src-<version>.tar.gz` — clean source archive
   - `durg-cms-bundle-<version>-amd64.tar.gz` — prebuilt deployment bundle with production `vendor/`, compiled `public/build/` assets, `offline/` installer & compose files, `sites/`, `branding/`, `docs/`, `release.env`, and inner `SHA256SUMS`
   - `SHA256SUMS` and per-file `.sha256` checksum files
3. Publishes a GitHub Release with auto-generated release notes and attached artifacts.

To verify downloaded release packages:
```bash
sha256sum -c SHA256SUMS
```

---

## Source Layout

| Path | Description |
|---|---|
| `app/`, `bootstrap/`, `config/`, `database/`, `resources/`, `routes/` | Laravel 12 web application |
| `security/` | DURG security layer (applied and verified by `scripts/durg-security.sh`) |
| `branding/` | SVG/PNG brand assets, theme CSS and Tailwind tokens |
| `docker/` | Container definitions (`Dockerfile.offline`, `Dockerfile.phpbase`, nginx, php) |
| `offline/` | Air-gapped installer, Caddyfile, Docker Compose stack and `durgctl` CLI |
| `scripts/` | Build, branding, security verification and dependency scripts |
| `sites/` | Site commissioning scripts and privilege matrix |
| `docs/` | Release notes, test records, audit reports and screenshots |
| `tests/` | PHPUnit unit and feature test suite |
| `.github/workflows/` | Automated CI testing and release packaging workflows |
