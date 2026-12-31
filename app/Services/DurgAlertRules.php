<?php

namespace App\Services;

use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallConfigBackup;
use App\Models\FirewallSummary;
use Illuminate\Support\Carbon;

/**
 * DURG-CMS 2.9.0: the alert rules of the fleet dashboard.
 *
 * evaluate() turns what DURG-CMS knows about one unit (cached status, last security summary, baseline,
 * configuration backup) into alert specifications; sync() keeps the firewall_alerts table in step: a
 * matching rule opens or updates its alert, a rule that no longer matches resolves it. Only the categories
 * that could be evaluated are resolved, so an unreachable unit keeps its other alerts.
 *
 *   critical  integrity changed, unit offline > 5 min (rc11; counted from the first failed status poll), GUI certificate expired
 *   high      IDS high-severity alerts, one source >= 100 IDS alerts, IDS or antivirus stopped while on,
 *             signatures > 30 days, >= 20 failed logins, gateway down, disk >= 90 %, certificate <= 7 days
 *   warning   firmware differs from the baseline, configuration backup failing or > 35 days, certificate
 *             <= 30 days, disk >= 80 %, signatures 8-30 days, antivirus detections, >= 5 failed logins,
 *             no integrity baseline, integrity differences explained by package changes
 */
class DurgAlertRules
{
    public const OFFLINE_AFTER_MIN = 5;      // rc11 (owner decision 12 Dec 2026): was 15
    public const IDS_SOURCE_BURST = 100;
    public const LOGINS_HIGH = 20;
    public const LOGINS_WARN = 5;
    public const REOPEN_MIN = 60;            // 3.3: back within this time = the same alert, not a new one
    public const LOSS_PCT = 20;              // 3.3: gateway quality
    public const DELAY_MS = 500;
    public const SUMMARY_STALE_MIN = 60;     // 3.3: the unit answers, but its security summary does not arrive
    public const VPN_DOWN_MIN = 10;

    /**
     * @return array{alerts: array<int, array>, categories: array<int, string>}
     */
    public function evaluate(Firewall $fw, ?array $status, ?FirewallSummary $sum, ?string $baseline, ?FirewallConfigBackup $backup, ?Carbon $now = null): array
    {
        $now ??= now();
        $alerts = [];
        $add = function (string $key, string $sev, string $cat, string $title, ?string $detail = null, array $evidence = [], ?string $advice = null, int $count = 1) use (&$alerts) {
            $alerts[] = compact('key', 'sev', 'cat', 'title', 'detail', 'evidence', 'advice', 'count');
        };

        if ($status === null) {
            return ['alerts' => [], 'categories' => []];          // never polled: nothing known yet
        }

        // ---- availability
        if (($status['online'] ?? true) === false) {
            $since = $sum?->offline_since;
            if ($since && $since->lte($now->copy()->subMinutes(self::OFFLINE_AFTER_MIN))) {
                $min = (int) $since->diffInMinutes($now);
                $add('offline', 'critical', 'availability', 'Unit offline',
                    'no answer for ' . self::duration($min) . ($status['error'] ?? null ? '; last error: ' . mb_substr((string) $status['error'], 0, 160) : ''),
                    ['offline since ' . $since->toDateTimeString() . ' (CMS time)', 'last poll ' . ($status['updated_at'] ?? '-')],
                    'Check power and the WAN or management link at the site. The dashboard keeps the last known values with their age.');
            }
            return ['alerts' => $alerts, 'categories' => ['availability']];
        }
        $cats = ['availability', 'health', 'lifecycle'];
        $d = is_array($status['data'] ?? null) ? $status['data'] : [];

        // ---- health: gateways and disk
        $gws = $d['gateways'] ?? ($status['gateways'] ?? []);
        if (is_array($gws) && $gws && array_keys($gws) !== range(0, count($gws) - 1)) {
            $gws = [$gws];
        }
        foreach (is_array($gws) ? $gws : [] as $gw) {
            $st = strtolower((string) ($gw['status'] ?? 'unknown'));
            if (!in_array($st, ['online', 'none', 'unknown', ''], true)) {
                $name = (string) ($gw['name'] ?? '?');
                $add('gw:' . mb_substr($name, 0, 60), 'high', 'health', "Gateway {$name} down",
                    trim('status ' . $st . (isset($gw['loss']) ? ', loss ' . $gw['loss'] : '') . (isset($gw['delay']) ? ', delay ' . $gw['delay'] : '')),
                    [], 'Traffic uses the other gateways if a gateway group is configured. Check the link and its provider.');
            } elseif ($st === 'online') {
                // 3.3: up, but bad
                $loss = (float) ($gw['loss'] ?? 0);
                $delay = (float) ($gw['delay'] ?? 0);
                if ($loss >= self::LOSS_PCT || $delay >= self::DELAY_MS) {
                    $name = (string) ($gw['name'] ?? '?');
                    $add('gwq:' . mb_substr($name, 0, 60), 'warning', 'health', "Gateway {$name} is slow or loses packets",
                        'loss ' . ($gw['loss'] ?? '-') . ', delay ' . ($gw['delay'] ?? '-'), [], 'Check the load on the link and ask its provider.');
                }
            }
        }
        $disks = $sum?->data['disk'] ?? null;
        if (!is_array($disks) && is_numeric($d['disk_usage'] ?? null)) {
            $disks = [['mount' => '/', 'used_pct' => (int) $d['disk_usage']]];
        }
        foreach (is_array($disks) ? $disks : [] as $dk) {
            $p = (int) ($dk['used_pct'] ?? 0);
            if ($p >= 80) {
                $add('disk:' . $dk['mount'], $p >= 90 ? 'high' : 'warning', 'health', "Disk {$p}% used ({$dk['mount']})", null, [],
                    'Lower the log retention or forward the logs to the SIEM; IDS and proxy logs grow fastest.');
            }
        }

        // ---- lifecycle: firmware baseline, configuration backup
        $pv = (string) ($d['product_version'] ?? '');
        if ($baseline && $pv !== '' && $pv !== 'DURG-FW') {
            $label = DurgFwApiService::releaseLabel($pv, (string) ($d['release'] ?? ''), $pv);
            if ($label !== $baseline) {
                $add('firmware', 'warning', 'lifecycle', "Firmware {$label} differs from baseline {$baseline}", null,
                    ['unit: ' . $label, 'baseline: ' . $baseline], 'Upgrade the unit in the next maintenance window, or change the baseline (durgctl baseline).');
            }
        }
        if ($backup === null) {
            if ($fw->created_at && $fw->created_at->lte($now->copy()->subDay())) {
                $add('backup', 'warning', 'lifecycle', 'No configuration backup yet', null, [], 'Run a backup from the firewall page (Backups).');
            }
        } elseif ($backup->status !== 'success') {
            $add('backup', 'warning', 'lifecycle', 'Configuration backup failing',
                mb_substr((string) ($backup->error_message ?: $backup->status), 0, 200), [], 'Run a manual backup and check that the CMS reaches the unit API.');
        } elseif ($backup->pulled_at && $backup->pulled_at->lte($now->copy()->subDays(35))) {
            $add('backup', 'warning', 'lifecycle', 'Last configuration backup ' . (int) $backup->pulled_at->diffInDays($now) . ' days ago', null, [],
                'The nightly job backs up configurations older than 30 days; check the scheduler and the worker.');
        }

        // ---- 3.3: the unit answers the status poll but not the security summary: IDS, integrity and VPN alerts are blind
        if ($sum?->source === 'summary' && $sum->collected_at && $sum->collected_at->lte($now->copy()->subMinutes(self::SUMMARY_STALE_MIN))) {
            $add('summary_stale', 'warning', 'health', 'Security summary missing for ' . self::duration((int) $sum->collected_at->diffInMinutes($now)),
                $sum->error, [], 'The unit is reachable but its security state is not known. Check the DURG-CMS service and the API user on the unit.');
        }

        // ---- the security summary (DURG-FW 4.0.21+; IDS only from the IDS API on older units)
        $s = $sum?->data;
        if (is_array($s)) {
            if (is_array($ids = $s['ids'] ?? null)) {
                $cats[] = 'ids';
                $a = $ids['alerts_24h'] ?? [];
                if (($ids['enabled'] ?? false) === true && ($ids['running'] ?? null) === false) {
                    $add('ids_down', 'high', 'ids', 'IDS/IPS is enabled but not running', null, [], 'Restart Intrusion Detection on the unit and read its log.');
                }
                if (($a['high'] ?? 0) > 0) {
                    $add('ids_high', 'high', 'ids', "IDS: {$a['high']} high-severity alerts in 24 h",
                        ($ids['mode'] ?? null) === 'ips' ? ($a['blocked'] ?? 0) . ' of ' . ($a['total'] ?? 0) . ' alerts dropped (IPS mode)' : 'IDS mode: detected, not blocked',
                        array_map(fn ($g) => "{$g['count']} x sid {$g['sid']} {$g['signature']} (severity {$g['severity']})", array_filter($ids['top_signatures'] ?? [], fn ($g) => ($g['severity'] ?? 3) <= 1)),
                        'Check the sources and block them if the traffic is not authorised; in IDS mode nothing is dropped.', (int) $a['high']);
                }
                foreach ($ids['top_sources'] ?? [] as $src) {
                    if (($src['count'] ?? 0) >= self::IDS_SOURCE_BURST) {
                        $add('ids_src:' . $src['ip'], 'high', 'ids', "IDS: {$src['ip']} triggered {$src['count']} alerts in 24 h", null,
                            array_map(fn ($g) => "{$g['count']} x {$g['signature']}", $ids['top_signatures'] ?? []),
                            'Find the host; if the traffic is not authorised (scan, exploit attempt), block it on this unit for a limited time (Block IP).', (int) $src['count']);
                    }
                }
                if (($ids['enabled'] ?? false) === true && is_int($age = $ids['rules_age_days'] ?? null) && $age > 7) {
                    $add('ids_rules', $age > 30 ? 'high' : 'warning', 'ids', "IDS rules {$age} days old",
                        'rule pack ' . ($ids['rules_date'] ?? '?') . ($ids['rules_version'] ? ', ET ' . $ids['rules_version'] : ''), [],
                        'Load a current signature pack from verified media (durg-sigpack.sh, sigload).');
                }
            }
            if (is_array($av = $s['av'] ?? null)) {
                $cats[] = 'av';
                $on = ($av['clamav_enabled'] ?? false) === true || ($av['cicap_enabled'] ?? false) === true;
                if ($on && ($av['clamav_running'] ?? null) === false) {
                    $add('av_down', 'high', 'av', 'Antivirus enabled but the antivirus engine is not running', null, [], 'Start the antivirus engine on the unit; web content scanning cannot scan without it.');
                }
                if ($on && is_int($age = $av['db_age_days'] ?? null) && $age > 7) {
                    $add('av_db', $age > 30 ? 'high' : 'warning', 'av', "Antivirus signatures {$age} days old",
                        'daily ' . ($av['daily_version'] ?? '?') . ' of ' . ($av['db_date'] ?? '?'), [],
                        'Load a current signature pack from verified media.');
                }
                if (($n = (int) ($av['detections_24h'] ?? 0)) > 0) {
                    $add('av_detect', 'warning', 'av', "Antivirus blocked {$n} " . ($n === 1 ? 'file' : 'files') . ' in 24 h', null,
                        array_map(fn ($x) => "{$x['count']} x {$x['name']}", $av['top_detections'] ?? []),
                        'The files were blocked. Find the client that fetched them and check it for infection.', $n);
                }
            }
            if (is_array($g = $s['integrity'] ?? null)) {
                $cats[] = 'integrity';
                if (($g['baseline'] ?? null) === false) {
                    $add('integrity', 'warning', 'integrity', 'No file-integrity baseline', null, [], 'Record one on the unit: configctl durg integrity baseline.');
                } elseif (($g['result'] ?? '') === 'changed') {
                    $add('integrity', 'critical', 'integrity', "Integrity check: {$g['changed_count']} system " . ((int) $g['changed_count'] === 1 ? 'file' : 'files') . ' changed',
                        'check of ' . self::when($g['last_check'] ?? null) . self::fileHint($g['changed'] ?? [], (int) $g['changed_count']), $g['changed'] ?? [],
                        'Treat as possible tampering: isolate the unit, compare with the release spec (integrity.sh verify-release), re-install from the signed image if the change is not explained.',
                        (int) $g['changed_count']);
                } elseif (($g['result'] ?? '') === 'package_changes') {
                    $add('integrity', 'warning', 'integrity', 'Integrity differences after a package change', 'pkg check is clean', $g['changed'] ?? [],
                        'If the package change was planned, accept it on the unit: configctl durg integrity baseline.');
                }
            }
            if (is_array($l = $s['logins'] ?? null)) {
                $cats[] = 'access';
                $n = (int) ($l['failed_24h'] ?? 0);
                if ($n >= self::LOGINS_WARN) {
                    $add('logins', $n >= self::LOGINS_HIGH ? 'high' : 'warning', 'access', "{$n} failed logins in 24 h",
                        "web GUI {$l['gui']}, SSH {$l['ssh']}, console {$l['console']}",
                        array_map(fn ($x) => "{$x['ip']}: {$x['count']}", $l['top_sources'] ?? []),
                        'Possible password guessing. Check that only the management network reaches the GUI and SSH; block an unknown source for a limited time (Block IP).', $n);
                }
            }
            if (is_array($ai = $s['ai'] ?? null) && ($ai['enabled'] ?? false) === true) {
                $cats[] = 'ai';
                if (($n = (int) ($ai['pending'] ?? 0)) > 0) {
                    $hi = collect($ai['top'] ?? [])->contains(fn ($t) => in_array(strtolower((string) ($t['severity'] ?? '')), ['high', 'critical'], true));
                    $add('ai_findings', $hi ? 'high' : 'warning', 'ai', "AI assistant: {$n} " . ($n === 1 ? 'finding waits' : 'findings wait') . ' for a decision', null,
                        array_map(fn ($t) => '[' . ($t['severity'] ?? '?') . '] ' . ($t['title'] ?? ''), $ai['top'] ?? []),
                        'Review them on the unit (Services: DURG AI): approve or reject each suggestion. Nothing is changed without an approval.', $n);
                }
            }
            if (is_array($v = $s['vpn'] ?? null)) {
                $cats[] = 'vpn';
                foreach (\App\Models\VpnExpectation::where('firewall_id', $fw->id)->get() as $e) {
                    if ($why = self::vpnDown($e, $v, $now)) {
                        $add('vpn:' . $e->kind . ':' . mb_substr($e->peer, 0, 90), 'high', 'vpn', "VPN down: {$e->label}", $why, [],
                            'Check the internet link and the VPN settings on both sides. Remove the connection from the list on the alerts page if it is no longer needed.');
                    }
                }
            }
            if (is_array($c = $s['cert'] ?? null) && is_int($days = $c['gui_days_left'] ?? null)) {
                $cats[] = 'cert';
                if ($days <= 30) {
                    $add('cert', $days < 0 ? 'critical' : ($days <= 7 ? 'high' : 'warning'), 'cert',
                        $days < 0 ? 'Web GUI certificate expired' : "Web GUI certificate expires in {$days} days", 'valid to ' . self::when($c['gui_expires'] ?? null), [],
                        'Renew it on the unit (System: DURG-CMS, or System: Trust: Certificates).');
                }
            }
        }
        return ['alerts' => $alerts, 'categories' => $cats];
    }

    /** 3.3: why an expected VPN connection counts as down; null = up, or not known */
    public static function vpnDown(\App\Models\VpnExpectation $e, array $vpn, Carbon $now): ?string
    {
        if ($e->kind === 'ipsec') {
            $n = (int) ($vpn['ipsec_established'] ?? 0);

            return $n < $e->minimum ? "{$n} of {$e->minimum} IPsec connections established" : null;
        }
        foreach ($vpn['peers'] ?? [] as $p) {
            if (($p['id'] ?? null) !== $e->peer) {
                // after an update to kit 144 the unit names the key of a peer that was chosen by its address
                if ("{$p['tunnel']}|" . preg_replace('/:\d+$/', '', (string) ($p['endpoint'] ?? '')) !== $e->peer) {
                    continue;
                }
                if ($e->exists) {
                    $e->update(['peer' => $p['id'], 'label' => mb_substr((string) $p['name'], 0, 100)]);
                }
            }
            if ($p['state'] === 'connected') {
                return null;
            }
            $hs = $p['last_handshake'] ? Carbon::parse($p['last_handshake']) : null;

            // a quiet peer renews its handshake late
            return $hs && $hs->gt($now->copy()->subMinutes(self::VPN_DOWN_MIN)) ? null
                : 'last handshake ' . ($hs ? self::when($p['last_handshake']) : 'never');
        }

        // the unit does not list every peer
        return (int) ($vpn['wireguard_peers'] ?? 0) > count($vpn['peers'] ?? []) ? null : 'the peer is no longer configured on the unit';
    }

    /** opens, updates and resolves the alerts of one unit; returns [opened, updated, resolved] */
    public function sync(Firewall $fw, array $result, ?Carbon $now = null): array
    {
        $now ??= now();
        $open = FirewallAlert::where('firewall_id', $fw->id)->whereNull('resolved_at')->get()->keyBy('rule_key');
        $seen = [];
        $o = $u = $r = 0;
        foreach ($result['alerts'] as $a) {
            $seen[$a['key']] = true;
            $vals = ['severity' => $a['sev'], 'category' => $a['cat'], 'title' => mb_substr($a['title'], 0, 200),
                'detail' => $a['detail'] !== null ? mb_substr($a['detail'], 0, 500) : null,
                'evidence' => array_values(array_slice($a['evidence'], 0, 20)), 'advice' => $a['advice'] ? mb_substr($a['advice'], 0, 500) : null,
                'count' => max(1, $a['count']), 'last_seen_at' => $now];
            if ($cur = $open->get($a['key'])) {
                // a worse severity asks for attention again
                if ($cur->acknowledged_at && FirewallAlert::SEVERITIES[$a['sev']] < FirewallAlert::SEVERITIES[$cur->severity]) {
                    $vals += ['acknowledged_at' => null, 'acknowledged_by' => null, 'ack_comment' => null];
                }
                if ($cur->severity !== $a['sev']) {
                    $cur->record('severity', "{$cur->severity} to {$a['sev']}");
                }
                $cur->update($vals);
                $u++;
            } elseif ($old = FirewallAlert::where('firewall_id', $fw->id)->where('rule_key', $a['key'])
                ->where('resolved_at', '>=', $now->copy()->subMinutes(self::REOPEN_MIN))->orderByDesc('id')->first()) {
                // 3.3: a problem that comes and goes stays one alert. It is mailed again when it is critical, worse than
                // before, or was already reported as resolved.
                $again = $a['sev'] === 'critical' || $old->resolved_mailed_at || FirewallAlert::SEVERITIES[$a['sev']] < FirewallAlert::SEVERITIES[$old->severity];
                $old->update($vals + ['resolved_at' => null, 'resolved_mailed_at' => null] + ($again ? ['mailed_at' => null, 'acknowledged_at' => null, 'acknowledged_by' => null, 'ack_comment' => null] : []));
                $old->record('reopened', $a['detail']);
                $o++;
            } else {
                FirewallAlert::create($vals + ['firewall_id' => $fw->id, 'rule_key' => $a['key'], 'first_seen_at' => $now])->record('opened', $a['detail']);
                $o++;
            }
        }
        foreach ($open as $key => $cur) {
            if (!isset($seen[$key]) && in_array($cur->category, $result['categories'], true)) {
                $cur->update(['resolved_at' => $now]);
                $cur->record('resolved');
                $r++;
            }
        }
        return [$o, $u, $r];
    }

    /** an ISO time from a unit, shown in the CMS time zone ("?" when missing or unreadable) */
    public static function when(?string $iso): string
    {
        try {
            return $iso ? Carbon::parse($iso)->setTimezone(config('app.timezone'))->format('Y-m-d H:i') : '?';
        } catch (\Throwable $e) {
            return '?';
        }
    }

    public static function duration(int $min): string
    {
        if ($min < 60) {
            return "{$min} min";
        }
        if ($min < 1440) {
            return intdiv($min, 60) . ' h ' . ($min % 60) . ' min';
        }
        return intdiv($min, 1440) . ' d ' . intdiv($min % 1440, 60) . ' h';
    }

    /** 3.1: the first changed files in the alert line ("· index.php, password.php, +30 more") */
    public static function fileHint(array $changed, int $count): string
    {
        $names = [];
        foreach (array_slice($changed, 0, 3) as $line) {
            if (preg_match('#(/[^\s]+)#', (string) $line, $m)) {
                $names[] = basename($m[1]);
            }
        }
        if (! $names) {
            return '';
        }
        $more = $count - count($names);

        return ' · ' . implode(', ', $names) . ($more > 0 ? ", +{$more} more" : '');
    }
}
