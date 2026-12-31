# DURG-CMS Operations & Deployment Manual

**Version:** 3.2.0-rc13

This guide covers air-gapped Linux installation, upgrades, TLS certificate management, backup/restore, IP-blocking safety, and security auditing for DURG-CMS hosts.

---

## 1. Host Prerequisites

- **OS:** 64-bit Linux (x86_64)
- **Privileges:** `root` / `sudo` access
- **Resources:** 2+ vCPU, 4 GB+ RAM recommended, sufficient disk for backups and firmware update packs
- **Network:** Air-gapped compatible (no internet access required at runtime). Allow inbound TCP `443` (and `80` for HTTPS redirect) from operator workstations, and outbound HTTPS to enrolled DURG-FW management interfaces.
- **Docker:** Included as static binaries inside offline release bundles (`docker-engine/`).

---

## 2. Verifying Release Packages

Before installing or upgrading, verify checksums:

```bash
sha256sum -c SHA256SUMS
```

For signed offline bundles, verify the inner signature against the pinned public key:

```bash
openssl dgst -sha256 -verify cms-bundle-signing.pub \
  -signature SHA256SUMS.sig SHA256SUMS
```

Expected output: `Verified OK`.

---

## 3. Fresh Installation

From an extracted offline bundle:

```bash
sudo ./install.sh --https 192.168.10.5
```

`install.sh` automatically:
1. Verifies bundle checksums (and pins the bundle signing key if signed).
2. Installs Docker Engine & Compose if not already present.
3. Generates unique database passwords, Redis password, and Laravel `APP_KEY`.
4. Configures Caddy for TLS 1.2/1.3 HTTPS-only access with the DURG-FW `intermediate` cipher policy.
5. Starts hardened read-only PHP containers without extra Linux capabilities.

---

## 4. TLS Certificate Management

- **Self-signed (default):** Generated automatically on the host at install time.
- **Organisation-issued certificate:**
  ```bash
  sudo durgctl cert --import /path/to/fullchain.pem /path/to/privkey.pem
  ```

---

## 5. Backup & Restore

- **Host backup:**
  ```bash
  sudo durgctl backup
  ```
  Backups omit multi-GB firmware update packs (`3.2.0-rc3+`) to keep archives manageable.
- **Configuration history (3.3):** the versions in `storage/app` are encrypted with `APP_KEY`. The host backup contains both; without the key they cannot be read.
- **Upgrade procedure:** Always run `sudo durgctl backup` before extracting a new release bundle and running `install.sh`.

---

## 6. IP Blocking & Safety

- DURG-CMS automatically excludes its own host addresses via `DURG_NEVER_BLOCK` (populated during install/upgrade since `3.2.0-rc3`) so operators cannot accidentally lock out the management console itself.

---

## 7. Security Auditing & Integrity

```bash
sudo durgctl security-audit      # Check container, TLS, secret and runtime posture
sudo durgctl sites --privileges  # Review enrolled API privilege tiers
sudo durgctl status              # Inspect running services
sudo durgctl logs                # Inspect recent logs
```

---

## 8. STQC / EAL4 Reference Documents

The formal delivery package (`05-EAL4-documents-cms-3.2.0-rc13/`) includes `.docx` and `.pdf` versions of:
- Security Target
- EAL4 Evidence
- ADV-ARC-TDS (Security Architecture and TOE Design)
- ADV-FSP (Functional Specification)
- AGD (Preparative Procedures and Operational Guidance)
- ALC (Life-Cycle Support)
- ATE (Test Coverage and Depth)
- AVA (Developer Vulnerability Analysis)

See also:
- [`TEST-RECORD-3.2.0-rc13.md`](TEST-RECORD-3.2.0-rc13.md)
- [`RELEASE-NOTE-3.2.0-rc13.txt`](RELEASE-NOTE-3.2.0-rc13.txt)
- [`durg-cms-privileges.md`](durg-cms-privileges.md)
- [`../SECURITY-DURG.md`](../SECURITY-DURG.md)
- [`../offline/README-OFFLINE.md`](../offline/README-OFFLINE.md)
