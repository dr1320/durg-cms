<?php

namespace App\Services;

use App\Models\Firewall;

/**
 * DURG-CMS 2.9.0: reads the security summary of one DURG-FW unit.
 *
 * DURG-FW 4.0.21 and later answer GET api/durgcms/status/summary (privilege api-durgcms-status, held by
 * both tiers) with one JSON object (schema 1). Older units do not have it (404, or 403 for the privilege):
 * the IDS part is then read from the IDS API (manage tier only), the rest stays unknown.
 *
 * Returns ['source' => summary|ids-api|none, 'data' => array|null, 'error' => string|null,
 *          'reachable' => bool].
 */
class DurgSecurityCollector
{
    public const NEEDS = 'needs DURG-FW 4.0.21 or later (status summary)';

    public function collect(Firewall $firewall, ?DurgFwApiService $api = null): array
    {
        $api ??= FirewallApiFactory::make($firewall);
        $api->setApiTimeout(20);

        try {
            $r = $api->get('/api/durgcms/status/summary');
            if (is_array($r) && isset($r['schema']) && (int) $r['schema'] >= 1) {
                if (! empty($r['ai']['installed'])) {
                    $r['ai'] = array_merge($r['ai'], $this->aiDetails($api));
                }
                return ['source' => 'summary', 'data' => self::normalize($r), 'error' => null, 'reachable' => true];
            }
            $err = is_array($r) ? (string) ($r['message'] ?? 'no summary') : 'no summary';
        } catch (\Exception $e) {
            $code = (int) $e->getCode();
            if (!in_array($code, [401, 403, 404], true)) {
                // unreachable or failing: the caller keeps the last summary
                return ['source' => 'none', 'data' => null, 'error' => self::short($e->getMessage()), 'reachable' => false];
            }
            $err = self::NEEDS;
        }

        $ids = $this->idsFromApi($api);
        if ($ids !== null) {
            return ['source' => 'ids-api', 'data' => self::normalize(['schema' => 0, 'ids' => $ids]), 'error' => $err, 'reachable' => true];
        }
        return ['source' => 'none', 'data' => null, 'error' => $err, 'reachable' => true];
    }

    /**
     * 3.1: the language model and the rule-assistant accuracy from the unit's AI API. Optional: the
     * CMS privilege for it comes with DURG-FW 4.0.26; before that (403) the fields stay empty.
     */
    public function aiDetails(DurgFwApiService $api): array
    {
        $out = [];
        try {
            $st = $api->get('/api/durgai/tools/status');
            if (is_array($st) && is_string($st['model'] ?? null) && preg_match('/language model:\s*(.+)/', $st['model'], $m)) {
                $out['model'] = DurgFleetDashboard::aiModelName(trim($m[1]),
                    preg_match('/sha256:\s*([0-9a-f]{12})/', $st['model'], $h) ? $h[1] : null);
            }
            $ev = $api->get('/api/durgai/tools/evalstatus');
            if (is_array($ev) && ($ev['status'] ?? '') === 'done' && (int) ($ev['total'] ?? 0) > 0) {
                $out['accuracy'] = ['passed' => (int) $ev['passed'], 'total' => (int) $ev['total'],
                    'model_only' => (int) ($ev['passed_model_only'] ?? 0), 'finished' => (int) ($ev['finished'] ?? 0)];
            }
        } catch (\Exception $e) {
            $out['details_error'] = (int) $e->getCode() === 403 ? 'needs DURG-FW 4.0.26 or later (AI privilege)' : 'not available';
        }
        return $out;
    }

    /** IDS state and the alerts of the last 24 h from the IDS API (units before 4.0.21) */
    public function idsFromApi(DurgFwApiService $api): ?array
    {
        try {
            $st = $api->get('/api/ids/service/status');
        } catch (\Exception $e) {
            return null;
        }
        $running = is_array($st) && strtolower((string) ($st['status'] ?? '')) === 'running';
        $enabled = $running ? true : null;
        $mode = null;
        try {
            $set = $api->get('/api/ids/settings/get');
            $g = is_array($set) ? ($set['ids']['general'] ?? null) : null;
            if (is_array($g)) {
                $enabled = (string) ($g['enabled'] ?? '0') === '1';
                $m = $g['mode'] ?? null;
                if (is_array($m)) {            // option field: ['pcap' => ['selected' => 1, ...], ...]
                    $m = array_key_first(array_filter($m, fn ($o) => !empty($o['selected'])));
                }
                $mode = $m === null ? null : (in_array($m, ['netmap', 'divert'], true) ? 'ips' : 'ids');
            }
        } catch (\Exception $e) {
            // settings unreadable: keep what the service status says
        }
        $ids = [
            'enabled' => $enabled,
            'mode' => $mode,
            'running' => $running,
            'rules_date' => null, 'rules_age_days' => null, 'rules_version' => null,
            'alerts_24h' => ['total' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'blocked' => 0],
            'alerts_by_hour' => array_fill(0, 24, 0),
            'top_signatures' => [], 'top_sources' => [],
        ];
        try {
            $q = $api->post('/api/ids/service/queryAlerts', ['current' => 1, 'rowCount' => 500, 'searchPhrase' => '']);
            if (!is_array($q) || empty($q['rows'] ?? [])) {
                $q = $api->get('/api/ids/service/queryAlerts', ['current' => 1, 'rowCount' => 500]);
            }
        } catch (\Exception $e) {
            return $ids;
        }
        $since = time() - 86400;
        $sig = $sigName = $sigSev = $src = [];
        foreach ((is_array($q) ? ($q['rows'] ?? []) : []) as $row) {
            $t = strtotime((string) ($row['timestamp'] ?? ''));
            if ($t === false || $t < $since) {
                continue;
            }
            $sev = (int) ($row['alert_severity'] ?? 3);
            $ids['alerts_24h']['total']++;
            $ids['alerts_24h'][$sev <= 1 ? 'high' : ($sev == 2 ? 'medium' : 'low')]++;
            if (($row['alert_action'] ?? '') === 'blocked') {
                $ids['alerts_24h']['blocked']++;
            }
            $ids['alerts_by_hour'][min(23, max(0, 23 - intdiv(time() - $t, 3600)))]++;
            $sid = (string) (int) ($row['alert_sid'] ?? 0);
            $sig[$sid] = ($sig[$sid] ?? 0) + 1;
            $sigName[$sid] = (string) ($row['alert'] ?? '');
            $sigSev[$sid] = min($sigSev[$sid] ?? 3, $sev);
            $ip = (string) ($row['src_ip'] ?? '');
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                $src[$ip] = ($src[$ip] ?? 0) + 1;
            }
        }
        arsort($sig);
        foreach (array_slice($sig, 0, 5, true) as $sid => $c) {
            $ids['top_signatures'][] = ['sid' => (string) $sid, 'count' => $c, 'signature' => $sigName[$sid], 'severity' => $sigSev[$sid]];
        }
        arsort($src);
        foreach (array_slice($src, 0, 5, true) as $ip => $c) {
            $ids['top_sources'][] = ['ip' => (string) $ip, 'count' => $c];
        }
        return $ids;
    }

    /**
     * Only the known keys with the expected types survive: the summary comes from a unit and is shown
     * on pages and stored, so nothing else is taken over.
     */
    public static function normalize(array $r): array
    {
        $int = fn ($v) => is_numeric($v) ? (int) $v : null;
        $str = fn ($v, $n = 160) => is_scalar($v) && $v !== '' ? mb_substr(preg_replace('/[^\P{C}]/u', '', (string) $v), 0, $n) : null;
        $bool = fn ($v) => is_bool($v) ? $v : null;
        $ip = fn ($v) => filter_var($v, FILTER_VALIDATE_IP) ? (string) $v : null;

        $out = ['schema' => $int($r['schema'] ?? 0) ?? 0, 'generated' => $str($r['generated'] ?? null, 40),
            'product_version' => $str($r['product_version'] ?? null, 40), 'uptime_s' => $int($r['uptime_s'] ?? null)];

        if (is_array($i = $r['ids'] ?? null)) {
            $a = is_array($i['alerts_24h'] ?? null) ? $i['alerts_24h'] : [];
            $hours = array_values(array_map(fn ($v) => max(0, (int) $v), array_slice(is_array($i['alerts_by_hour'] ?? null) ? $i['alerts_by_hour'] : [], 0, 24)));
            $out['ids'] = [
                'enabled' => $bool($i['enabled'] ?? null), 'mode' => in_array($i['mode'] ?? null, ['ids', 'ips'], true) ? $i['mode'] : null,
                'running' => $bool($i['running'] ?? null), 'rules_date' => $str($i['rules_date'] ?? null, 10),
                'rules_age_days' => $int($i['rules_age_days'] ?? null), 'rules_version' => $str($i['rules_version'] ?? null, 20),
                'alerts_24h' => array_map(fn ($k) => max(0, (int) ($a[$k] ?? 0)), ['total' => 'total', 'high' => 'high', 'medium' => 'medium', 'low' => 'low', 'blocked' => 'blocked']),
                'alerts_by_hour' => count($hours) === 24 ? $hours : array_fill(0, 24, 0),
                'top_signatures' => [], 'top_sources' => [],
            ];
            foreach (array_slice(is_array($i['top_signatures'] ?? null) ? $i['top_signatures'] : [], 0, 5) as $s) {
                if (is_array($s)) {
                    $out['ids']['top_signatures'][] = ['sid' => $str($s['sid'] ?? null, 12), 'signature' => $str($s['signature'] ?? null),
                        'count' => max(0, (int) ($s['count'] ?? 0)), 'severity' => $int($s['severity'] ?? null)];
                }
            }
            foreach (array_slice(is_array($i['top_sources'] ?? null) ? $i['top_sources'] : [], 0, 5) as $s) {
                if (is_array($s) && $ip($s['ip'] ?? null)) {
                    $out['ids']['top_sources'][] = ['ip' => $s['ip'], 'count' => max(0, (int) ($s['count'] ?? 0))];
                }
            }
        }
        if (is_array($v = $r['av'] ?? null)) {
            $out['av'] = [];
            foreach (['clamav_enabled', 'clamav_running', 'cicap_enabled', 'cicap_running'] as $k) {
                $out['av'][$k] = $bool($v[$k] ?? null);
            }
            $out['av'] += ['db_date' => $str($v['db_date'] ?? null, 10), 'db_age_days' => $int($v['db_age_days'] ?? null),
                'daily_version' => $int($v['daily_version'] ?? null), 'detections_24h' => max(0, (int) ($v['detections_24h'] ?? 0)), 'top_detections' => []];
            foreach (array_slice(is_array($v['top_detections'] ?? null) ? $v['top_detections'] : [], 0, 5) as $d) {
                if (is_array($d)) {
                    $out['av']['top_detections'][] = ['name' => $str($d['name'] ?? null, 100), 'count' => max(0, (int) ($d['count'] ?? 0))];
                }
            }
        }
        if (is_array($g = $r['integrity'] ?? null)) {
            $out['integrity'] = ['baseline' => $bool($g['baseline'] ?? null), 'baseline_date' => $str($g['baseline_date'] ?? null, 40),
                'last_check' => $str($g['last_check'] ?? null, 40),
                'result' => in_array($g['result'] ?? null, ['never', 'clean', 'changed', 'package_changes'], true) ? $g['result'] : null,
                'changed_count' => max(0, (int) ($g['changed_count'] ?? 0)),
                'changed' => array_values(array_filter(array_map(fn ($l) => $str($l, 200), array_slice(is_array($g['changed'] ?? null) ? $g['changed'] : [], 0, 20))))];
        }
        if (is_array($l = $r['logins'] ?? null)) {
            $out['logins'] = ['failed_24h' => max(0, (int) ($l['failed_24h'] ?? 0)), 'gui' => max(0, (int) ($l['gui'] ?? 0)),
                'ssh' => max(0, (int) ($l['ssh'] ?? 0)), 'console' => max(0, (int) ($l['console'] ?? 0)), 'top_sources' => []];
            foreach (array_slice(is_array($l['top_sources'] ?? null) ? $l['top_sources'] : [], 0, 5) as $s) {
                if (is_array($s) && $ip($s['ip'] ?? null)) {
                    $out['logins']['top_sources'][] = ['ip' => $s['ip'], 'count' => max(0, (int) ($s['count'] ?? 0))];
                }
            }
        }
        if (is_array($c = $r['cert'] ?? null)) {
            $out['cert'] = ['gui_expires' => $str($c['gui_expires'] ?? null, 40), 'gui_days_left' => $int($c['gui_days_left'] ?? null)];
        }
        if (is_array($r['disk'] ?? null)) {
            $out['disk'] = [];
            foreach (array_slice($r['disk'], 0, 6) as $d) {
                if (is_array($d) && ($m = $str($d['mount'] ?? null, 40))) {
                    $out['disk'][] = ['mount' => $m, 'used_pct' => max(0, min(100, (int) ($d['used_pct'] ?? 0))), 'size_mb' => $int($d['size_mb'] ?? null)];
                }
            }
        }
        if (is_array($p = $r['pf'] ?? null)) {
            $out['pf'] = ['states' => $int($p['states'] ?? null), 'blocked_packets' => $int($p['blocked_packets'] ?? null)];
        }
        // 3.3: functions the unit offers to DURG-CMS (kit 144+)
        $out['features'] = array_values(array_filter(is_array($r['features'] ?? null) ? array_slice($r['features'], 0, 20) : [], fn ($f) => is_string($f) && preg_match('/\A[a-z0-9_]{1,30}\z/', $f)));
        // 3.3: VPN connections (DURG-FW kit 142+); the id is the peer's key when the unit sends it (kit 144+)
        if (is_array($v = $r['vpn'] ?? null)) {
            $out['vpn'] = ['peers' => []];
            foreach (['wireguard_peers', 'wireguard_connected', 'ipsec_established', 'ipsec_connecting', 'openvpn_instances', 'ipsec_auth_failures'] as $k) {
                $out['vpn'][$k] = max(0, (int) ($v[$k] ?? 0));
            }
            foreach (array_slice(is_array($v['peers'] ?? null) ? $v['peers'] : [], 0, 50) as $p) {
                if (is_array($p) && ($t = $str($p['tunnel'] ?? null, 20))) {
                    $end = $str($p['endpoint'] ?? null, 60) ?? '-';
                    $key = preg_match('#\A[A-Za-z0-9+/=]{8,44}\z#', (string) ($p['key'] ?? '')) ? $p['key'] : preg_replace('/:\d+$/', '', $end);
                    $out['vpn']['peers'][] = ['id' => "{$t}|{$key}", 'name' => $str($p['name'] ?? null, 60) ?? "{$t} {$end}", 'tunnel' => $t, 'endpoint' => $end,
                        'state' => in_array($p['state'] ?? null, ['connected', 'idle', 'never'], true) ? $p['state'] : 'never',
                        'last_handshake' => $str($p['last_handshake'] ?? null, 40)];
                }
            }
        }
        // DURG-FW 4.0.22: Layer 7 applications, AI assistant, components
        if (is_array($ap = $r['apps'] ?? null)) {
            $out['apps'] = ['total' => max(0, (int) ($ap['total'] ?? 0)), 'blocked' => max(0, (int) ($ap['blocked'] ?? 0)), 'top' => [], 'by_category' => []];
            foreach (array_slice(is_array($ap['top'] ?? null) ? $ap['top'] : [], 0, 10) as $x) {
                if (is_array($x) && ($n = $str($x['app'] ?? null, 60))) {
                    $out['apps']['top'][] = ['app' => $n, 'category' => $str($x['category'] ?? null, 30) ?? '', 'count' => max(0, (int) ($x['count'] ?? 0)), 'blocked' => max(0, (int) ($x['blocked'] ?? 0))];
                }
            }
            foreach (array_slice(is_array($ap['by_category'] ?? null) ? $ap['by_category'] : [], 0, 20, true) as $k => $v) {
                if (is_string($k) && preg_match('/^[a-z0-9_-]{1,30}$/', $k)) {
                    $out['apps']['by_category'][$k] = max(0, (int) $v);
                }
            }
        }
        if (is_array($ai = $r['ai'] ?? null)) {
            $out['ai'] = ['installed' => $bool($ai['installed'] ?? null), 'enabled' => $bool($ai['enabled'] ?? null), 'llm' => $bool($ai['llm'] ?? null),
                'pending' => max(0, (int) ($ai['pending'] ?? 0)), 'active_blocks' => max(0, (int) ($ai['active_blocks'] ?? 0)), 'top' => [],
                'model' => DurgFleetDashboard::aiModelName($str($ai['model'] ?? null, 80)), 'details_error' => $str($ai['details_error'] ?? null, 80),
                'accuracy' => is_array($ai['accuracy'] ?? null) ? ['passed' => max(0, (int) ($ai['accuracy']['passed'] ?? 0)),
                    'total' => max(0, (int) ($ai['accuracy']['total'] ?? 0)), 'model_only' => max(0, (int) ($ai['accuracy']['model_only'] ?? 0)),
                    'finished' => max(0, (int) ($ai['accuracy']['finished'] ?? 0))] : null];
            foreach (array_slice(is_array($ai['top'] ?? null) ? $ai['top'] : [], 0, 5) as $t) {
                if (is_array($t)) {
                    $out['ai']['top'][] = ['severity' => $str($t['severity'] ?? null, 12), 'title' => $str($t['title'] ?? null, 160)];
                }
            }
        }
        if (is_array($c = $r['components'] ?? null)) {
            $ok = ['ids' => ['off', 'standard', 'full'], 'apps' => ['0', '1'], 'av' => ['0', '1'], 'ai' => ['off', 'detect', 'llm', 'missing']];
            $out['components'] = [];
            foreach ($ok as $k => $vals) {
                if (in_array((string) ($c[$k] ?? ''), $vals, true)) {
                    $out['components'][$k] = (string) $c[$k];
                }
            }
        }
        return $out;
    }

    private static function short(string $m): string
    {
        return mb_substr(preg_replace('/\s+/', ' ', $m), 0, 290);
    }
}
