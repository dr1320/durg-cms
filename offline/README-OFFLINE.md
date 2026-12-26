# DURG-CMS — Air-gapped installation

This bundle contains everything needed to run DURG-CMS on a Linux machine
with **no network access**: application images, database, cache, HTTPS proxy,
and a static Docker Engine for machines that don't have Docker.

DURG-CMS is derived from AdmixCentral and redistributed with its authors'
permission — see `NOTICE`.

## Requirements (target machine)

- 64-bit Linux with systemd (Ubuntu, Debian, Fedora, RHEL-family, Arch…), matching the bundle architecture
- 4 GB RAM, 10 GB free disk, `iptables` installed (standard on desktop distros)
- `sudo` access

## 1. Verify the bundle after transfer

```bash
sha256sum -c durg-cms-offline-<version>-<arch>.tar.sha256
tar -xf durg-cms-offline-<version>-<arch>.tar
cd durg-cms-offline-<version>-<arch>
```

`install.sh` checks every file again against `SHA256SUMS` before installing.

## 2. Install

DURG-CMS is served over **HTTPS only**, like the DURG-FW web GUI. Pick one:

```bash
sudo ./install.sh --https 192.168.10.5                    # other machines:      https://192.168.10.5
sudo ./install.sh --https cms.hq.local --san 192.168.10.5 # a name and an address in the certificate
sudo ./install.sh                                         # this computer only:  https://localhost
```

Port 80 only redirects to HTTPS; the application itself has no open port.

The installer:
1. verifies the bundle, installs Docker if missing, loads the images;
2. writes `/opt/durg-cms/.env` with freshly generated secrets;
3. starts everything (the database is created on first start); containers
   restart automatically after reboot.

Then open **`<address>/setup`** in a browser and create the administrator. The
hostname field there is fixed to the address chosen above; change it later
with `sudo durgctl url https://<host>`. **Enable 2FA** for the administrator
straight away.

### Web certificate

As on DURG-FW, the installer creates a **self-signed certificate** on this host
(RSA 3072, 2 years; subject `C=IN, O=DURG NGFW, OU=DURG-CMS, CN=<host>`; names: the
host, `localhost`, `127.0.0.1` and every `--san`). TLS 1.2/1.3 with the DURG-FW
"intermediate" cipher policy. The installer prints the certificate's SHA-256
fingerprint: the browser warns the first time, compare the fingerprint it shows,
then accept (or import `/opt/durg-cms/durg-cms-cert.pem` into the browser).

```bash
sudo durgctl cert                          # show it (and save durg-cms-cert.pem)
sudo durgctl cert --renew [names/IPs...]   # new self-signed certificate (same names, plus any given)
sudo durgctl cert --import cert.pem key.pem   # a certificate issued by your organisation
```

HSTS is sent only with an imported certificate (as DURG-FW: with a self-signed
certificate, HSTS would make the browser refuse the site).

## 3. Daily operations

```bash
sudo durgctl status
sudo durgctl logs app          # or worker, reverb, web, db
sudo durgctl stop | start | restart
sudo durgctl artisan about
```

## 4. Backups

```bash
sudo durgctl backup                    # -> /var/backups/durg-cms/durg-cms-backup-<date>.tar
sudo durgctl backup /media/usb         # to removable media
```

A backup holds the database, uploaded files, `.env` and, once created, the
enrollment keypair (`sites/enroll`). The `APP_KEY` inside `.env` decrypts every
stored firewall credential and the enrollment key decrypts DURG-FW enrollment
files, so keep backups encrypted and physically secured.

Restore onto a fresh machine with the same (or newer) bundle:

```bash
sudo ./install.sh --restore durg-cms-backup-<date>.tar
```

## 5. Adding DURG-FW units

Once per DURG-CMS host, create the enrollment keypair: `sudo durgctl enroll-keygen`
(then `--show` prints the certificate and its SHA-256 fingerprint). Give
`/opt/durg-cms/sites/enroll/cms-enroll.crt` and the fingerprint to the firewalls.

On each DURG-FW, **System › DURG-CMS** enrolls the unit (tier, this host's address,
interfaces) and makes an encrypted enrollment file. In DURG-CMS, **Firewalls ›
Import enrollment file**: choose the group and upload the file. The firewall is
added with its API key, certificate pin, tier and API-user expiry; nobody sees the
key. A newer file of the same site (after *Renew* on the firewall) installs the new
key; an older one is refused. On the host the same import is
`sudo durgctl enroll-import durg-cms-enroll-<site>-<date>.p7m --group "<name>"` (`--company` is the old name of the option).
Delete the enrollment file afterwards.

A unit enrolled in the **monitor** tier is read-only in DURG-CMS (the firewall
refuses changes from that key anyway).

```bash
sudo durgctl baseline 4.0.119             # the release every unit should run (status board, durgctl sites)
sudo durgctl sites --privileges           # check every managed unit: TLS, pin, key, release, clock, privileges
sudo durgctl fleet-ca /path/fleet-ca.pem  # optional: one CA for all firewall certificates
sudo durgctl workers 4                    # large fleets (check: sudo durgctl queue)
```

The release of a unit is shown on its dashboard and on the site status board
(`durgfw-version` on the firewall console: `4.0.119` from DURG-FW 26.7.4_119, the build number such as
`26.7.4_118` for older units).

## 6. Upgrading

Transfer and verify a newer bundle, then from its directory:

```bash
sudo durgctl backup
sudo ./install.sh --upgrade
```

Data is kept; database migrations run automatically on start. The previous
`.env` is saved as `/opt/durg-cms/.env.bak-<timestamp>`.

An install from before 2.6.5 that used plain HTTP (or the old local-CA HTTPS mode) is
switched to HTTPS with a self-signed certificate for its address; add names with
`--san` (`sudo ./install.sh --upgrade --san 192.168.10.5`). Open it at `https://<address>`.

## Air-gap notes

- **Clock:** 2FA codes fail if the clock drifts. Sync the machine to a local
  NTP server (DURG-FW can provide one).
- **Firewall certificates:** Let's Encrypt isn't reachable. Either issue every
  DURG-FW GUI certificate from one internal CA (`durgctl fleet-ca`), or pin each
  firewall's own certificate: `sudo durgctl sites` fetches it and shows the pin
  for comparison with the firewall console.
- **No map, no online lookups:** the firewall and group pages show a site status
  board (online, release, last backup, certificate trust) instead of a map, and
  addresses are typed in; nothing is looked up on the internet.
- **Updates:** the in-app updater is disabled. Upgrades arrive only as new
  bundles through your approved transfer process.
- **Email:** no mail relay is configured; set the `MAIL_*` values in
  `/opt/durg-cms/.env` if you have an internal SMTP server, then
  `sudo durgctl restart`.

## Troubleshooting

| Symptom | Fix |
|---|---|
| `bundle is for amd64, this machine is arm64` | Use the bundle built for this CPU |
| Docker won't start | `journalctl -u docker -e`; check `iptables` is installed |
| Page loads but live stats don't update | Check the browser console. The WebSocket should connect to `/app/...` on the same address |
| Installer can't write `.env` | `sudo chown 82:0 /opt/durg-cms/.env && sudo chmod 660 /opt/durg-cms/.env` |
| Can't reach a firewall | `sudo durgctl sites` shows TLS / API / clock status per site |
