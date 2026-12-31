# DURG-CMS Developer Manual

**Version:** 3.2.0-rc13
**Stack:** Laravel 12 · PHP 8.4.1+ (the container image ships 8.5) · MySQL 8.4 · Redis 7 · Vite 7 · Tailwind CSS · Alpine.js

This manual covers the architecture, repository layout, local development workflow, security hardening layer, testing suite, offline bundle build process, and automated CI/release pipelines for DURG-CMS.

---

## Table of Contents

1. [Architecture Overview](#1-architecture-overview)
2. [Source Code Layout](#2-source-code-layout)
3. [Local Development Setup](#3-local-development-setup)
4. [Key Internal Services](#4-key-internal-services)
5. [Security Hardening Layer](#5-security-hardening-layer)
6. [Branding & Frontend Theming](#6-branding--frontend-theming)
7. [Testing & Static Checks](#7-testing--static-checks)
8. [Building Offline Air-Gapped Bundles](#8-building-offline-air-gapped-bundles)
9. [CI/CD & Automated Releases](#9-cicd--automated-releases)
10. [Contributing Conventions](#10-contributing-conventions)

---

## 1. Architecture Overview

```mermaid
flowchart TB
    subgraph Host["Air-Gapped Linux Host (Docker Compose)"]
        Caddy["Caddy 2 (TLS 1.2/1.3, Port 443)"]
        Nginx["Nginx 1.27 (Web Front End)"]
        App["PHP-FPM App (Read-Only FS)"]
        Worker["Queue Worker & Scheduler"]
        MySQL["MySQL 8.4"]
        Redis["Redis 7 (Password Auth)"]
    end

    Browser["Operator Browser"] -->|HTTPS| Caddy
    Caddy -->|HTTP| Nginx
    Nginx -->|FastCGI| App
    App --> MySQL
    App --> Redis
    Worker --> MySQL
    Worker --> Redis
    Worker -->|"Pinned TLS REST API"| FW["DURG-FW Units (4.0.42 / 4.0.43)"]
```

DURG-CMS is derived from AdmixCentral and maintained as a DURG-FW-focused fork (see [`NOTICE`](../NOTICE)).

---

## 2. Source Code Layout

| Path | Description |
|---|---|
| `app/Console/Commands/` | Artisan CLI commands (`DurgAlertMail`, `DurgBaseline`, `DurgEnrollImport`, `DurgPackImport`, `DurgSecurityAudit`, `DurgSitesExport`, `DurgUnlock`, `DurgVerifyUnit`, etc.) |
| `app/Http/Controllers/` | Web & API controllers (`FirewallController`, `FirewallEnrollmentController`, `FirewallAlertsController`, `SystemBackupController`, etc.) |
| `app/Services/` | Core business logic (`DurgFwApiService`, `DurgFleetDashboard`, `DurgSecurityCollector`, `DurgAlertRules`, `DurgHome`, etc.) |
| `app/Providers/` | Service providers including `MailConfigServiceProvider` and `DurgSecurityServiceProvider` |
| `config/` | Laravel and DURG-specific configuration (`durg-security.php`, `session.php`, etc.) |
| `database/` | Migrations, factories, and seeders |
| `resources/views/` | Blade templates using Tailwind CSS and Alpine.js |
| `routes/` | Web and API route definitions (`/groups`, `/firewalls`, `/dashboard`, `/home`, etc.) |
| `security/` | Master copies of security middleware, rules, CAPTCHA, lockout, audit, and image-sanitisation classes |
| `branding/` | SVG/PNG brand assets, `BRAND.md`, `durg-theme.css`, and `tailwind.durg.js` |
| `docker/` | Container images (`Dockerfile.offline`, `Dockerfile.phpbase`), `entrypoint.sh`, Nginx & PHP-FPM configs |
| `offline/` | Air-gapped runtime bundle files (`compose.yml`, `Caddyfile`, `install.sh`, `durgctl.sh`, `tls-cert.sh`) |
| `scripts/` | Idempotent build, branding, security, and offline-store scripts |
| `sites/` | Site commissioning scripts and OPNsense-derived privilege matrix (`durg-cms-privileges.csv/.md`) |
| `tests/` | PHPUnit `Unit/` and `Feature/` suites (180 tests, 1,388 assertions) |
| `.github/workflows/` | Automated GitHub Actions pipelines (`ci.yml`, `release.yml`) |

---

## 3. Local Development Setup

### Prerequisites
- PHP `^8.4.1` (`8.5` recommended, as in the container image) with extensions: `mbstring`, `xml`, `ctype`, `iconv`, `intl`, `pdo_sqlite`, `sqlite3`, `curl`, `zip`, `bcmath`, `gd`, `openssl`, `sodium`, `fileinfo`
- Composer v2
- Node.js 22+ and npm
- Docker Engine (optional, recommended for isolated testing)

### Quick Start
```bash
git clone https://github.com/dr1320/durg-cms.git
cd durg-cms

composer install --no-interaction --prefer-dist
npm ci
npm run build

cp .env.example .env
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
```

---

## 4. Key Internal Services

- **`App\Services\DurgFwApiService`** — Communicates with enrolled DURG-FW units over HTTPS REST API using the pinned TLS certificate public key from enrollment.
- **`App\Services\DurgSecurityCollector`** — Polls and normalises the 5-minute security summary payload (`IDS`, `App`, `AV`, `AI`, `FIM`, `Cert`, `Disk`).
- **`App\Services\DurgFleetDashboard`** — Computes fleet status rows, functional AI labels (`aiLabel()`, `aiModelName()` — never exposing third-party model names since `3.2.0-rc9`), and compliance metrics.
- **`App\Services\DurgAlertRules`** — Evaluates alert rules including the 5-minute offline threshold (`3.2.0-rc11`), HA pair alerts (`3.2.0-rc12`), and severity escalation clearing acknowledgements.
- **`App\Services\DurgHome`** — Builds the `/home` security posture briefing score and worst-site-first summary.

> **Provider Note (`MailConfigServiceProvider`):** On boot, `MailConfigServiceProvider` queries `system_settings`. When running PHPUnit without MySQL, pass `DB_CONNECTION=sqlite DB_DATABASE=:memory:` and invoke `./vendor/bin/phpunit` directly (rather than `php artisan key:generate` against a MySQL `.env`).

---

## 5. Security Hardening Layer

DURG-CMS applies and verifies hardening rules via `scripts/durg-security.sh` (backed by master files in `security/`):

```bash
bash scripts/durg-security.sh --dry-run   # Verify all 27 security invariants
bash scripts/durg-security.sh --apply     # Apply idempotently during builds
```

Key enforced controls include:
- Minimum 12-character encryption password for backups
- Upload size limits on restore archives, logos, and favicons
- Image sanitisation (magic bytes check, pixel cap, rebuilt as PNG; SVG logos rejected)
- Session defaults: 20-minute idle timeout, `SameSite=strict`
- Sign-in CAPTCHA, account lockout, and audit trail middleware
- Output escaping for toast notifications

---

## 6. Branding & Frontend Theming

- Source assets live in `branding/` (light/dark SVG logos, shield mark, favicon, PWA icons, and `preview.png`).
- Apply or re-verify branding idempotently with:
  ```bash
  bash scripts/apply-branding.sh --apply
  ```
- Color tokens (Navy `#0B2D5B`, Primary `#1A5FE0`, Accent `#FF8A00`, Dark page `#0B1626`, Dark primary `#5B9BFF`) are defined in `branding/BRAND.md`, `branding/durg-theme.css`, and `tailwind.durg.js`.

![DURG-CMS Brand Pack](screenshots/brand-pack.png)

---

## 7. Testing & Static Checks

Run the full verification suite locally (matches CI):

```bash
# Composer validation
composer validate --strict

# PHP syntax lint across all source and test files
find app config database routes security tests -type f -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null

# PHPUnit suite (uses in-memory SQLite from phpunit.xml)
DB_CONNECTION=sqlite DB_DATABASE=:memory: ./vendor/bin/phpunit

# Dependency vulnerability audit
composer audit --locked
npm audit --omit=dev

# Shell script syntax checks
for f in offline/*.sh scripts/*.sh docker/entrypoint.sh docker/nginx/*.sh sites/*.sh; do
  [ -f "$f" ] && bash -n "$f"
done

# DURG security invariants
bash scripts/durg-security.sh --dry-run
```

---

## 8. Building Offline Air-Gapped Bundles

Air-gapped builds use `docker/Dockerfile.offline` with `--network none` and local `durg.local/*` base images. See [`offline/README-OFFLINE-BUILD.md`](../offline/README-OFFLINE-BUILD.md) for creating an offline source store (`scripts/make-offline-source.sh`) and building signed bundles:

```bash
bash build.sh 3.2.0-rc13
DURG_BUNDLE_SIGN_KEY=/secure/bundle.key bash build.sh 3.2.0-rc13
```

---

## 9. CI/CD & Automated Releases

### Quality gate (`scripts/check.sh`)
Run it before every merge. It is the main gate; GitHub CI is optional and runs the same script.

```bash
bash scripts/check.sh                 # PHP 8.4.1+, composer, Node.js 22, shellcheck and gitleaks installed
bash scripts/check.sh --fetch-tools   # downloads the pinned shellcheck and gitleaks (Linux x86_64)
bash scripts/check.sh --docker        # only Docker needed (add --php 8.4 for the other supported PHP)
```

It checks the lock files, PHP and shell syntax, PHPUnit, Larastan, Pint, ShellCheck, Gitleaks (files and history),
`composer audit`, `npm audit`, licences and the DURG security layer. It works on a copy of the checkout and needs
access to the package registries.

- The report is `check-report/report.md`, the output of each check is in `check-report/logs/`.
- Results are PASS, FAIL or NOT RUN. Exit code: 0 all passed, 1 a failure, 2 no failure but something did not run.
- Findings that existed when a check was added are in `quality/`. New ones fail. Fix old ones when you work on the
  file and remove their lines; do not add lines to make a new finding pass.
- A package with a licence outside `quality/licenses.json` fails until it is reviewed and added there.

### Continuous Integration (`.github/workflows/ci.yml`)
Triggered on pushes and pull requests to `main`: `scripts/check.sh` on **PHP 8.4 & 8.5**, then an **Audit Report** job
that lists skipped, cancelled and missing jobs as NOT RUN.

### Automated Release Pipeline (`.github/workflows/release.yml`)
Triggered on any `v*` tag push (e.g., `v3.2.0`) or manual `workflow_dispatch`:
1. Runs the full test and Vite production build suite.
2. Packages:
   - `durg-cms-src-<version>.tar.gz` — clean source archive
   - `durg-cms-bundle-<version>-amd64.tar.gz` — prebuilt deployment bundle with production `vendor/`, compiled `public/build/`, `offline/` installer & compose files, `sites/`, `branding/`, `docs/`, `release.env`, and inner `SHA256SUMS`
   - `SHA256SUMS` and per-file `.sha256` checksum files
3. Uploads workflow artifacts and publishes the GitHub Release automatically.

To cut a new release:
```bash
echo "3.2.0" > VERSION
git add VERSION && git commit -m "Bump version to 3.2.0"
git tag -a v3.2.0 -m "DURG-CMS 3.2.0"
git push origin main --tags
```

---

## 10. Contributing Conventions

- Never commit `.env`, private keys (`*.key`, `*-key.pem`), `vendor/`, `node_modules/`, `dist/`, `deps/`, or runtime logs (`storage/logs/*.log`).
- Use **functional component names** in user-facing UI, errors, and alerts (avoid leaking third-party package, daemon, or model names).
- Keep all security changes aligned with master files in `security/` and verified via `scripts/durg-security.sh --dry-run`.
- Add or update PHPUnit tests in `tests/Unit/` or `tests/Feature/` for every behavioral change.
