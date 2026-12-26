# Commissioning DURG-FW sites for DURG-CMS

For **DURG-FW kit .45 and .46** (OPNsense 26.7.4 base). DURG-CMS talks to each firewall's
built-in REST API over HTTPS on a private management path. The steps below use the
hardening controls DURG-FW ships (`durg-ratelimit`, least-privilege audit, login
captcha, air-gapped NTP) instead of working around them.

```
DURG-CMS host ──► HQ DURG-FW (WireGuard hub) ══ tunnel ══► Site DURG-FW :443 (API)
```

DURG-FW renames its top-level menus (`GUI_MENU_NAMES=1`). Paths below give the
DURG-FW name with the upstream name in brackets:

| DURG-FW menu | Upstream |
|---|---|
| Command Center | Lobby |
| Appliance Management | System |
| Network Interfaces | Interfaces |
| Security Policies | Firewall |
| Secure Tunnels (VPN) | VPN |
| Infrastructure Services | Services |

## On each DURG-FW (once)

1. **Management path.** Secure Tunnels (VPN) > WireGuard: peer to the HQ hub with a
   tunnel address, e.g. `10.255.0.11/32`. Assign the WireGuard device as `MGMT` under
   Network Interfaces > Assignments and enable it. Appliance Management > Settings >
   Administration > Listen interfaces: `MGMT` (plus LAN for local admins).
2. **Let DURG-CMS through the management guard.** On the console or SSH, with the
   address the firewall sees for the DURG-CMS host (the hub address if the hub NATs):

   ```sh
   durg-ratelimit exempt add 10.10.0.20     # never rate-limited (120 new connections / 10 s)
   durg-ratelimit allow add  10.10.0.20     # stays allowed when you run "enforce on"
   ```

   Without the exemption a busy dashboard or several operators can trip the rate
   limit, and the firewall then blocks DURG-CMS for `MGMT_BLOCK_MINUTES` (10).
3. **Rule.** Security Policies > Rules > MGMT: pass TCP from the DURG-CMS address to
   *This Firewall*, port 443. Never expose the GUI/API on WAN.
4. **API group.** Appliance Management > Access > Groups > Add `durg-cms` with the
   privileges in `durg-cms-privileges.md` (monitor or manage tier). **Not** `admins`:
   DURG-FW's least-privilege audit fails any API user in a full-administrator group.
5. **API user.** Appliance Management > Access > Users > Add `durg-cms`: random
   password, login shell none, member of `durg-cms` only, and an **Expiration date**
   (DURG-FW requires one; e.g. 12 months). Save, then click the key icon to download
   the API key file. Note the expiry date for `sites.csv`.
6. **Certificate.** Pick one mode for the whole fleet:
   - *Fleet CA (recommended for many sites):* issue each firewall's GUI certificate
     from one internal CA, with CN and an IP Alternative Name equal to the tunnel
     address. Appliance Management > Settings > Administration > SSL certificate.
   - *Per-site pin:* keep each firewall's own certificate; DURG-CMS pins its key.
7. **Time.** DURG-FW runs `DURG_NTP_MODE=airgap`: point it and the DURG-CMS host at
   the same internal NTP source. More than 60 s of drift breaks 2FA and is flagged.
8. **Audit.** On the firewall: `sh durg-verify.sh --runtime` must pass the
   least-privilege check for `durg-cms` (no full-admin group, account expiry set).

The login captcha (`GUI_LOGIN_CAPTCHA=1`) does not affect DURG-CMS: it uses API keys,
never the login page. That is also why DURG-CMS no longer offers "generate the key
from web admin credentials".

## Enrollment keypair (once per DURG-CMS host, before building DURG-FW kit .46 images)

DURG-FW kit .46 can write each unit's API key and secret into an enrollment file
encrypted to a DURG-CMS certificate (`CMS_ENROLL_CERT`), so the file can travel
on USB or through a closed site's tunnel and only this host can read it.

```bash
durgctl enroll-keygen            # creates sites/enroll/cms-enroll.key (600) + cms-enroll.crt
durgctl enroll-keygen --show     # subject, expiry, SHA-256 fingerprint
durgctl enroll-keygen --test     # key/cert match + encrypt/decrypt exactly as DURG-FW does
```

Copy **only** `sites/enroll/cms-enroll.crt` to the DURG-FW build host as
`/root/durg-keys/cms-enroll.crt` and compare the fingerprint there. The private key
never leaves this host; it is included in `durgctl backup`. It refuses to replace
an existing keypair unless you add `--force`; the old pair is then kept in
`sites/enroll/old-<date>/`, because files from images built with the old
certificate still need it.

## Adding enrolled units to DURG-CMS

DURG-FW units are enrolled on **System › DURG-CMS** (or `durg-cms-enroll` on the
console): the tier (manage or monitor), this host's address and the interfaces are
chosen there, and the unit writes `durg-cms-enroll-<site_id>-<date>.p7m`, encrypted
to this host's enrollment certificate.

In DURG-CMS: **Firewalls › Import enrollment file**, choose the group, upload the
file. Or on the host:

```bash
durgctl enroll-import --dry-run durg-cms-enroll-br37-20261127.p7m   # decrypt and check only
durgctl enroll-import durg-cms-enroll-br37-20261127.p7m --group "Branch offices"
```

The firewall is added with its API key and secret, the pin of its certificate, its
tier and its API user's expiry. No key file is written anywhere. A file is refused
when it is not DURG-FW, its address is not its tunnel address, another firewall uses
that address, it was made for another DURG-CMS, it is older than the one already
imported for the site (`--force` to override), or it is plaintext. A newer file of
a known site (after **Renew** on the firewall, also after a tier change) replaces
the key. Delete the enrollment files after the import.

Units with a management tunnel: `durgctl wg-keys` prints `site_id,wg_pubkey` for
the hub (`sh durg-cms-peers.sh sites.csv --keys wg-keys.csv`).

## On the DURG-CMS host

```bash
durgctl baseline 4.0.119             # the release every unit should run (durgfw-version on the unit)
durgctl fleet-ca /path/fleet-ca.pem  # fleet-CA mode only
durgctl sites                        # every managed unit should say OK
durgctl sites --privileges           # also checks the durg-cms group (manage or monitor tier)
```

`durgctl sites` checks exactly the firewalls DURG-CMS manages (it exports them from
the database into a throw-away container; no key file stays on disk).

## What `durgctl sites` reports

| Result | Meaning | Fix |
|---|---|---|
| OK | Ready | Add it in DURG-CMS |
| TLS-ONLY | Reachable, no API key stored | import its enrollment file |
| AUTH | Key rejected | New key; check the user is not expired |
| PRIV / PRIVS | Group lacks privileges | Add the listed ones (step 4) |
| PRODUCT | Not a DURG-FW build | Reinstall from the DURG-FW ISO |
| VERSION | Differs from `baseline.txt` | Update the firewall from your mirror |
| CA | Certificate not from the fleet CA for this address | Reissue (step 6) |
| PIN | Certificate key differs from the one in the enrollment file (`pins.csv`); the API key is not sent | Re-enroll after a planned certificate change, or remove the site's line from `pins.csv`; otherwise investigate the path |
| CERT | Certificate expired | Renew (step 6) |
| CLOCK | More than 60 s drift | Step 7 |
| USER-SOON / USER-EXP | API user expires within 30 days / expired | Extend the expiry, update `sites.csv` |
| FAIL | Unreachable | Tunnel, rule, listen interfaces; then `durg-ratelimit why <address>` on the firewall |

Re-run it monthly: it catches expiring certificates and users before they cut a
site off.
