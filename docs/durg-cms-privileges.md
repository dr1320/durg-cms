# durg-cms API user: privileges

Generated from the DURG-FW 26.7.4 ACL definitions (the base of DURG-FW kit .45) and every API
endpoint DURG-CMS calls: 270 endpoints, none needing *All pages*.
Grant these to a group named **durg-cms** on each DURG-FW, never `admins`: DURG-FW's
least-privilege audit (`durg-verify.sh --runtime`) fails any API user in a full-administrator group.

Choose one tier:

- **Monitor** (7 privileges): dashboards, health, gateways, interfaces, versions, the security summary. Read-mostly.
- **Manage** (55 privileges = monitor + 48): everything DURG-CMS can configure.

DURG-FW privileges cover whole pages, so some "monitor" privileges also allow changes on that page
(for example *System: Firmware* also allows updates). Remove any manage privilege for features you
never use from DURG-CMS: *System: Access: Management* in particular lets the key edit users and
groups, and *Diagnostics: Halt/Reboot system* lets it power-cycle the firewall.

## Monitor tier

| Privilege (GUI name) | Key |
|---|---|
| Diagnostics: Netstat | `page-diagnostics-netstat` |
| Lobby: Dashboard | `page-system-login-logout` |
| Services: Unbound | `page-services-unbound` |
| Status: Interfaces | `page-status-interfaces` |
| System: Firmware | `page-system-firmware-manualupdate` |
| System: Gateways | `page-system-gateways` |
| DURG-CMS: Status summary | `api-durgcms-status` |

`api-durgcms-status` (DURG-FW 4.0.21 and later, kit .50) allows only `api/durgcms/status/summary`: the
read-only summary the DURG-CMS dashboard collects every 5 minutes (IDS/IPS, antivirus, signature ages,
integrity, failed logins, certificate, disk). DURG-FW grants it at enrollment; older units do not have it.

## Manage tier (add to the monitor tier)

| Privilege (GUI name) | Key | Endpoints |
|---|---|---|
| Diagnostics: ARP Table | `page-diagnostics-arptable` | 1 |
| Diagnostics: Configuration History | `page-diagnostics-configurationhistory` | 2 |
| Diagnostics: Halt system | `page-diagnostics-haltsystem` | 1 |
| Diagnostics: Logs: Firewall: Live View | `page-diagnostics-logs-firewall-dynamic` | 2 |
| Diagnostics: Logs: System | `page-diagnostics-logs-system` | 2 |
| Diagnostics: NDP Table | `page-diagnostics-ndptable` | 1 |
| Diagnostics: Ping | `page-diagnostics-ping` | 1 |
| Diagnostics: Reboot System | `page-diagnostics-rebootsystem` | 1 |
| Diagnostics: Routing tables | `page-diagnostics-routingtables` | 1 |
| Diagnostics: Show States | `page-diagnostics-showstates` | 1 |
| Diagnostics: System Activity | `page-diagnostics-system-activity` | 1 |
| Diagnostics: Traceroute | `page-diagnostics-traceroute` | 1 |
| Firewall: Alias: Edit | `page-firewall-alias-edit` | 6 |
| Firewall: Categories | `page-firewall-categories` | 4 |
| Firewall: NAT: 1:1 | `page-firewall-nat-1-1-edit` | 7 |
| Firewall: NAT: Destination NAT | `page-firewall-nat-portforward-edit` | 7 |
| Firewall: NAT: Source NAT | `page-filter-snat-api` | 9 |
| Firewall: Rules [new] | `page-filter-api` | 7 |
| Firewall: Shaper | `page-firewall-trafficshaper` | 14 |
| Interfaces: LAGG: Edit | `page-interfaces-lagg-edit` | 4 |
| Interfaces: Loopback | `page-interfaces-loopback` | 6 |
| Interfaces: VLAN | `page-interfaces-vlan-edit` | 4 |
| Interfaces: VXLAN | `page-interfaces-vxlan` | 6 |
| Interfaces: Virtual IPs: Settings | `page-firewall-virtualipaddress-edit` | 6 |
| Interfaces: Virtual IPs: Status | `page-status-carp` | 1 |
| Services: Captive Portal | `page-services-captiveportal` | 8 |
| Services: DHCP: Kea(v4) | `page-dhcp-kea-v4` | 1 |
| Services: Dnsmasq DNS/DHCP: Settings | `page-services-dnsforwarder` | 8 |
| Services: Intrusion Detection | `page-services-ids` | 17 |
| Services: Monit | `page-services-monit` | 21 |
| Status: IPsec | `page-status-ipsec` | 2 |
| Status: IPsec: Leasespage | `page-status-ipsec-leases` | 1 |
| Status: IPsec: SAD | `page-status-ipsec-sad` | 1 |
| Status: IPsec: SPD | `page-status-ipsec-spd` | 4 |
| Status: Services | `page-status-services` | 4 |
| Status: System logs: IPsec VPN | `page-status-systemlogs-ipsecvpn` | 1 |
| Status: System logs: OpenVPN | `page-status-systemlogs-openvpn` | 1 |
| System: Access: Management | `page-system-usermanager` | 12 |
| System: High Availability | `page-system-hasync` | 2 |
| System: Settings: Cron | `page-system-cron` | 6 |
| System: Settings: Logging | `page-diagnostics-logs-settings-targets` | 10 |
| System: Static Routes | `page-system-staticroutes` | 7 |
| System: Trust: Authorities | `page-system-camanager` | 3 |
| System: Trust: Certificates | `page-system-certmanager` | 3 |
| System: Trust: Revocation | `page-system-crlmanager` | 4 |
| VPN: IPsec: Connections | `page-vpn-ipsec-connections` | 7 |
| VPN: OpenVPN: Instances | `page-openvpn-instances` | 3 |
| VPN: WireGuard: Configuration | `page-wireguard-config` | 19 |

Check a firewall's group from DURG-CMS: `durgctl sites --privileges` (one read-only request per
privilege; *MISSING* means the group lacks it, *NOT-INSTALLED* means that plugin is not on the unit).

Not covered by any privilege: log tabs for `core/auth`, `core/ntp`, `core/routes` and `core/dhcpd`,
which DURG-CMS requests but the DURG-FW 26.7 base does not have; those tabs stay empty either way.
