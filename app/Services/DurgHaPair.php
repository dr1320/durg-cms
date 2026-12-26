<?php

namespace App\Services;

use App\Models\Firewall;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * DURG-CMS 3.2.0-rc12: HA pairs (two DURG-FW units with CARP, pfsync and configuration sync).
 *
 * The status poll (every minute) reads the CARP state of each paired unit (one API call: get_vip_status) into
 * the cache "firewall_carp_<id>"; evaluate() then keeps the HA alerts in step (DurgAlertRules::sync, categories
 * "ha_unit" on each unit and "ha_pair" on the primary):
 *
 *   critical  ha_split     both firewalls MASTER for the same shared address
 *   critical  ha_nomaster  neither firewall MASTER for a shared address (both answer)
 *   high      ha_failover  the secondary holds the shared addresses (warning while the primary is in maintenance)
 *   high      ha_demoted   CARP priority lowered (demotion) for 5 minutes or more without maintenance mode, e.g. a
 *                          state sync (pfsync bulk update) that never completed after a power failure (lab item K13)
 *   warning   ha_maintenance  CARP maintenance mode is on
 */
class DurgHaPair
{
    public const STALE_AFTER_S = 180;
    public const DEMOTED_AFTER_MIN = 5;

    public static function key(int $id): string
    {
        return 'firewall_carp_' . $id;
    }

    /** the cached CARP state of a unit, or null when missing or older than STALE_AFTER_S */
    public static function state(?Firewall $fw): ?array
    {
        if (!$fw) {
            return null;
        }
        $s = Cache::get(self::key($fw->id));
        if (!is_array($s) || !isset($s['at']) || (time() - (int) $s['at']) > self::STALE_AFTER_S) {
            return null;
        }
        return $s;
    }

    /** read the CARP state from the unit (called by the status poll for paired units) */
    public static function refresh(Firewall $fw, $api): ?array
    {
        try {
            $d = $api->getCarpStatus()['data'] ?? null;
            if (!is_array($d)) {
                return null;
            }
            $prev = Cache::get(self::key($fw->id));
            $demotion = (int) ($d['demotion'] ?? 0);
            $maint = !empty($d['maintenance_mode']);
            $rows = [];
            foreach ($d['rows'] ?? [] as $r) {
                $rows[(string) ($r['vhid'] ?? '?') . '@' . (string) ($r['interface'] ?? '')] = [
                    'vhid' => (string) ($r['vhid'] ?? ''), 'interface' => (string) ($r['interface'] ?? ''),
                    'address' => (string) ($r['subnet'] ?? ''), 'status' => strtoupper((string) ($r['status'] ?? '')),
                ];
            }
            $s = ['at' => time(), 'enable' => !empty($d['enable']), 'maintenance' => $maint, 'demotion' => $demotion, 'rows' => $rows,
                // since when the priority has been lowered without maintenance mode (K13 detection)
                'demoted_since' => ($demotion > 0 && !$maint) ? ((is_array($prev) && !empty($prev['demoted_since'])) ? $prev['demoted_since'] : time()) : null];
            Cache::put(self::key($fw->id), $s, now()->addHour());
            return $s;
        } catch (\Throwable $e) {
            Log::info("Firewall [{$fw->id}] CARP state not read: " . $e->getMessage());
            return null;
        }
    }

    /** the role summary shown in the pages: MASTER | BACKUP | MIXED | null */
    public static function role(?array $s): ?string
    {
        if (!$s || !$s['rows']) {
            return null;
        }
        $st = array_values(array_unique(array_column($s['rows'], 'status')));
        return count($st) === 1 ? $st[0] : 'MIXED';
    }

    /** keep the HA alerts of this unit and of its pair in step */
    public static function evaluate(Firewall $fw, ?DurgAlertRules $rules = null): void
    {
        $rules ??= app(DurgAlertRules::class);
        if (!$fw->ha_peer_id) {
            $rules->sync($fw, ['alerts' => [], 'categories' => ['ha_unit', 'ha_pair']]);
            return;
        }
        // this unit
        $s = self::state($fw);
        if ($s) {
            $unit = [];
            if ($s['maintenance']) {
                $unit[] = self::alert('ha_maintenance', 'warning', 'ha_unit', 'CARP maintenance mode is on',
                    'This firewall hands the shared addresses to its partner and stays standby until maintenance mode is switched off (also after a reboot).',
                    [], 'Switch maintenance mode off on the CARP page when the work is done.');
            }
            if (!empty($s['demoted_since']) && (time() - (int) $s['demoted_since']) >= self::DEMOTED_AFTER_MIN * 60) {
                $min = intdiv(time() - (int) $s['demoted_since'], 60);
                $unit[] = self::alert('ha_demoted', 'high', 'ha_unit', 'CARP priority lowered for ' . DurgAlertRules::duration($min),
                    'demotion ' . (int) $s['demotion'] . ', maintenance mode off', ['demotion ' . (int) $s['demotion'], 'since ' . date('Y-m-d H:i', (int) $s['demoted_since'])],
                    'The firewall cannot take its role in the pair. Most often the state synchronisation with the partner did not complete after a power failure; a clean reboot of this firewall clears it. Check the SYNC link and the HA settings if it comes back.');
            }
            $rules->sync($fw, ['alerts' => $unit, 'categories' => ['ha_unit']]);
        }
        // the pair (alerts on the primary)
        $primary = $fw->ha_role === 'primary' ? $fw : $fw->haPeer;
        $secondary = $primary?->haPeer;
        if (!$primary || !$secondary || $secondary->ha_peer_id !== $primary->id) {
            return;
        }
        $p = self::state($primary);
        $q = self::state($secondary);
        if (!$p && !$q) {
            return;     // nothing known about either unit: the offline alerts speak
        }
        $pair = [];
        if ($p && $q) {
            $split = $none = [];
            foreach ($p['rows'] as $k => $r) {
                $o = $q['rows'][$k]['status'] ?? null;
                if ($r['status'] === 'MASTER' && $o === 'MASTER') {
                    $split[] = $r['address'] . ' (' . $r['interface'] . ')';
                } elseif ($r['status'] !== 'MASTER' && $o !== null && $o !== 'MASTER') {
                    $none[] = $r['address'] . ' (' . $r['interface'] . ')';
                }
            }
            if ($split) {
                $pair[] = self::alert('ha_split', 'critical', 'ha_pair', 'HA pair: both firewalls MASTER',
                    'Both ' . $primary->name . ' and ' . $secondary->name . ' claim ' . implode(', ', $split) . '.', $split,
                    'The firewalls do not hear each other on these networks (link, switch or VLAN problem). Traffic may go to either unit; fix the link between them.');
            }
            if ($none) {
                $pair[] = self::alert('ha_nomaster', 'critical', 'ha_pair', 'HA pair: no firewall holds ' . (count($none) === 1 ? 'a shared address' : 'the shared addresses'),
                    implode(', ', $none) . ' answered by neither unit.', $none,
                    'Both units are standby or have CARP off (maintenance on both, or priority lowered on both). Switch maintenance off on the primary, or reboot the unit that should hold the addresses.');
            }
        }
        $secHolds = $q && self::role($q) === 'MASTER';
        $priHolds = $p && self::role($p) === 'MASTER';
        if ($secHolds && !$priHolds) {
            $planned = $p && $p['maintenance'];
            $pair[] = self::alert('ha_failover', $planned ? 'warning' : 'high', 'ha_pair',
                'HA pair: ' . $secondary->name . ' (secondary) holds the shared addresses',
                $planned ? $primary->name . ' is in maintenance mode.' : ($p ? $primary->name . ' is ' . (self::role($p) ?? 'without CARP state') . '.' : $primary->name . ' does not answer.'),
                [], $planned ? 'Planned: switch maintenance off on the primary when the work is done.'
                    : 'Check the primary (power, links, CARP page). When it is healthy it takes the addresses back by itself.');
        }
        $rules->sync($primary, ['alerts' => $pair, 'categories' => ['ha_pair']]);
    }

    private static function alert(string $key, string $sev, string $cat, string $title, ?string $detail, array $evidence, ?string $advice): array
    {
        return ['key' => $key, 'sev' => $sev, 'cat' => $cat, 'title' => $title, 'detail' => $detail, 'evidence' => $evidence,
            'advice' => $advice, 'count' => 1];
    }

    /** link two firewalls (or unlink with $peer null); returns an error text or null */
    public static function link(Firewall $fw, ?Firewall $peer, string $role = 'primary'): ?string
    {
        $old = $fw->haPeer;
        if ($peer === null) {
            foreach (array_filter([$fw, $old]) as $u) {
                $u->update(['ha_peer_id' => null, 'ha_role' => null, 'ha_sync_items' => null]);
                Cache::forget(self::key($u->id));
                self::evaluate($u);
            }
            return null;
        }
        if ($peer->id === $fw->id) {
            return 'A firewall cannot be its own partner.';
        }
        if ($peer->company_id !== $fw->company_id) {
            return 'Both firewalls of a pair must belong to the same group.';
        }
        if ($peer->ha_peer_id && $peer->ha_peer_id !== $fw->id) {
            return $peer->name . ' is already paired with another firewall.';
        }
        if ($old && $old->id !== $peer->id) {
            $old->update(['ha_peer_id' => null, 'ha_role' => null, 'ha_sync_items' => null]);
            self::evaluate($old);
        }
        $role = $role === 'secondary' ? 'secondary' : 'primary';
        $primary = $role === 'primary' ? $fw : $peer;
        $items = null;
        try {
            $h = (new FirewallApiService($primary))->getHighAvailabilitySync();
            $h = $h['hasync'] ?? ($h['data']['hasync'] ?? []);
            $v = $h['syncitems'] ?? '';
            $items = is_array($v) ? implode(',', array_keys(array_filter($v, fn ($o) => !empty($o['selected'])))) : (string) $v;
        } catch (\Throwable $e) {
            // the banner then names the usual items
        }
        $fw->update(['ha_peer_id' => $peer->id, 'ha_role' => $role, 'ha_sync_items' => $items]);
        $peer->update(['ha_peer_id' => $fw->id, 'ha_role' => $role === 'primary' ? 'secondary' : 'primary', 'ha_sync_items' => $items]);
        return null;
    }

    /** sync items as words for the secondary's banner */
    public static function syncWords(?string $items): string
    {
        $names = ['aliases' => 'aliases', 'categories' => 'categories', 'rules' => 'firewall rules', 'nat' => 'NAT',
            'virtualip' => 'virtual IPs', 'shaper' => 'traffic shaper', 'schedules' => 'schedules', 'users' => 'users and groups',
            'certs' => 'certificates', 'dhcpd' => 'DHCP', 'ipsec' => 'IPsec', 'openvpn' => 'OpenVPN', 'wireguard' => 'WireGuard'];
        $list = array_values(array_filter(array_map('trim', explode(',', (string) $items))));
        if (!$list) {
            return 'aliases, firewall rules, NAT and virtual IPs';
        }
        return implode(', ', array_map(fn ($i) => $names[$i] ?? $i, $list));
    }
}
