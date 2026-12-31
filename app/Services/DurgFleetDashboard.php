<?php

namespace App\Services;

use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * DURG-CMS 2.9.0: the data of the fleet dashboard for one user (global admins: every unit; everyone else:
 * the units of their company). Reads only the database and the status cache: no call to a unit.
 */
class DurgFleetDashboard
{
    public function build(User $user, ?int $companyId = null): array
    {
        $q = Firewall::with(['company', 'securitySummary', 'configBackup'])->orderBy('name');
        if (!$user->isGlobalAdmin()) {
            $q->where('company_id', $user->company_id);
        } elseif ($companyId) {
            $q->where('company_id', $companyId);
        }
        $companies = $user->isGlobalAdmin()
            ? \App\Models\Company::whereIn('id', Firewall::select('company_id'))->orderBy('name')->pluck('name', 'id')->all() : [];
        $fws = $q->get();
        $baseline = (string) (SystemSetting::where('key', 'durg_baseline_release')->value('value') ?? '');

        $alerts = FirewallAlert::with(['firewall.company', 'acknowledgedBy'])->open()->visibleTo($user)
            ->whereIn('firewall_id', $fws->pluck('id'))->get()
            ->sortBy([fn ($a, $b) => FirewallAlert::SEVERITIES[$a->severity] <=> FirewallAlert::SEVERITIES[$b->severity],
                fn ($a, $b) => $b->last_seen_at <=> $a->last_seen_at])->values();
        $byFw = $alerts->groupBy('firewall_id');

        $units = [];
        $online = $offline = $pending = 0;
        $threat = ['ids_total' => 0, 'ids_blocked' => 0, 'ids_high' => 0, 'av' => 0, 'logins' => 0, 'ids_units' => 0, 'reporting' => 0,
            'apps_total' => 0, 'apps_blocked' => 0, 'ai_pending' => 0, 'ai_units' => 0];
        $appNames = [];
        $hours = array_fill(0, 24, 0);
        $sigs = $srcs = $avNames = $loginSrcs = [];
        $comp = ['fw' => [0, 0], 'integrity' => [0, 0], 'backup' => [0, 0], 'cert' => [0, 0], 'ids' => [0, 0], 'sig' => [0, 0]];
        $needsSummary = 0;
        $aiModels = $aiAcc = [];

        foreach ($fws as $fw) {
            $st = Cache::get('firewall_status_' . $fw->id);
            $d = is_array($st) && is_array($st['data'] ?? null) ? $st['data'] : [];
            $state = !is_array($st) ? 'pending' : (($st['online'] ?? true) === false ? 'offline' : 'online');
            match ($state) { 'online' => $online++, 'offline' => $offline++, default => $pending++ };
            $sum = $fw->securitySummary;
            $s = is_array($sum?->data) ? $sum->data : [];
            if ($sum === null || $sum->source !== 'summary') {
                $needsSummary++;
            }

            $pv = (string) ($d['product_version'] ?? '');
            $label = $pv !== '' && $pv !== 'DURG-FW' ? DurgFwApiService::releaseLabel($pv, (string) ($d['release'] ?? ''), $pv) : null;
            if ($baseline !== '' && $label !== null) {
                $comp['fw'][1]++;
                $comp['fw'][0] += $label === $baseline ? 1 : 0;
            }
            $ids = $s['ids'] ?? null;
            $av = $s['av'] ?? null;
            if ($ids || $av) {
                $threat['reporting']++;
            }
            if (is_array($ids)) {
                $a = $ids['alerts_24h'] ?? [];
                $threat['ids_total'] += $a['total'] ?? 0;
                $threat['ids_blocked'] += $a['blocked'] ?? 0;
                $threat['ids_high'] += $a['high'] ?? 0;
                $threat['ids_units'] += ($a['total'] ?? 0) > 0 ? 1 : 0;
                foreach (($ids['alerts_by_hour'] ?? []) as $i => $v) {
                    $hours[$i] = ($hours[$i] ?? 0) + (int) $v;
                }
                foreach ($ids['top_signatures'] ?? [] as $g) {
                    $k = (string) $g['sid'];
                    $sigs[$k] ??= ['name' => $g['signature'], 'count' => 0, 'units' => [], 'severity' => $g['severity'] ?? 3];
                    $sigs[$k]['count'] += $g['count'];
                    $sigs[$k]['units'][$fw->name] = true;
                }
                foreach ($ids['top_sources'] ?? [] as $x) {
                    $srcs[$x['ip']] ??= ['count' => 0, 'units' => []];
                    $srcs[$x['ip']]['count'] += $x['count'];
                    $srcs[$x['ip']]['units'][$fw->name] = true;
                }
                if (array_key_exists('enabled', $ids) && $ids['enabled'] !== null) {
                    $comp['ids'][1]++;
                    $comp['ids'][0] += ($ids['enabled'] && $ids['running']) ? 1 : 0;
                }
            }
            if (is_array($av)) {
                $threat['av'] += $av['detections_24h'] ?? 0;
                foreach ($av['top_detections'] ?? [] as $x) {
                    $avNames[$x['name']] ??= ['count' => 0, 'units' => []];
                    $avNames[$x['name']]['count'] += $x['count'];
                    $avNames[$x['name']]['units'][$fw->name] = true;
                }
            }
            if (is_array($ap = $s['apps'] ?? null)) {
                $threat['apps_total'] += $ap['total'] ?? 0;
                $threat['apps_blocked'] += $ap['blocked'] ?? 0;
                foreach ($ap['top'] ?? [] as $x) {
                    $appNames[$x['app']] ??= ['count' => 0, 'units' => [], 'name' => $x['app'] . ($x['category'] ? ' (' . $x['category'] . ')' : '')];
                    $appNames[$x['app']]['count'] += $x['count'];
                    $appNames[$x['app']]['units'][$fw->name] = true;
                }
            }
            if (is_array($aiS = $s['ai'] ?? null) && ($aiS['enabled'] ?? false)) {
                $threat['ai_units']++;
                $threat['ai_pending'] += $aiS['pending'] ?? 0;
            }
            if (is_array($l = $s['logins'] ?? null)) {
                $threat['logins'] += $l['failed_24h'] ?? 0;
                foreach ($l['top_sources'] ?? [] as $x) {
                    $loginSrcs[$x['ip']] ??= ['count' => 0, 'units' => []];
                    $loginSrcs[$x['ip']]['count'] += $x['count'];
                    $loginSrcs[$x['ip']]['units'][$fw->name] = true;
                }
            }
            if (is_array($g = $s['integrity'] ?? null) && ($g['result'] ?? null)) {
                $comp['integrity'][1]++;
                $comp['integrity'][0] += $g['result'] === 'clean' ? 1 : 0;
            }
            $bk = $fw->configBackup;
            $comp['backup'][1]++;
            $comp['backup'][0] += ($bk && $bk->status === 'success' && $bk->pulled_at && $bk->pulled_at->gt(now()->subDays(35))) ? 1 : 0;
            if (is_int($days = $s['cert']['gui_days_left'] ?? null)) {
                $comp['cert'][1]++;
                $comp['cert'][0] += $days > 30 ? 1 : 0;
            }
            $ia = $ids['rules_age_days'] ?? null;
            $aa = $av['db_age_days'] ?? null;
            if (is_int($ia) || is_int($aa)) {
                $comp['sig'][1]++;
                $comp['sig'][0] += (max((int) $ia, (int) $aa) <= 7) ? 1 : 0;
            }

            // 3.1: per-unit compliance (true met, false not met, null no data) for the compliance matrix
            $checks = [
                'fw' => $baseline === '' || $label === null ? null : $label === $baseline,
                'integrity' => is_array($g = $s['integrity'] ?? null) && ($g['result'] ?? null) ? $g['result'] === 'clean' : null,
                'backup' => $bk ? ($bk->status === 'success' && $bk->pulled_at && $bk->pulled_at->gt(now()->subDays(35))) : false,
                'cert' => is_int($days = $s['cert']['gui_days_left'] ?? null) ? $days > 30 : null,
                'ids' => is_array($ids) && array_key_exists('enabled', $ids) && $ids['enabled'] !== null ? (bool) ($ids['enabled'] && $ids['running']) : null,
                'sig' => is_int($ia) || is_int($aa) ? max((int) $ia, (int) $aa) <= 7 : null,
            ];
            if (is_array($aiS = $s['ai'] ?? null) && ($aiS['enabled'] ?? false)) {
                $mn = ! empty($aiS['model']) && ! str_starts_with((string) $aiS['model'], 'none') ? 'language model' : 'rules only';
                $aiModels[$mn] = ($aiModels[$mn] ?? 0) + 1;
                if (is_array($acc = $aiS['accuracy'] ?? null) && ($acc['total'] ?? 0) > 0) {
                    $aiAcc[] = (int) round(100 * $acc['passed'] / $acc['total']);
                }
            }

            $fa = $byFw->get($fw->id, collect());
            $worst = $fa->min(fn ($a) => FirewallAlert::SEVERITIES[$a->severity]);
            $gws = $d['gateways'] ?? [];
            if (is_array($gws) && $gws && array_keys($gws) !== range(0, count($gws) - 1)) {
                $gws = [$gws];
            }
            $gwUp = collect(is_array($gws) ? $gws : [])->filter(fn ($g) => in_array(strtolower((string) ($g['status'] ?? '')), ['online', 'none', ''], true))->count();
            $units[] = [
                'id' => $fw->id,
                'name' => $fw->name,
                'company' => $fw->company?->name,
                'company_id' => $fw->company_id,
                'url' => route('firewall.dashboard', $fw),
                'alerts_url' => route('firewall.alerts', $fw),
                'state' => $state,
                'offline_for' => $state === 'offline' && $sum?->offline_since ? DurgAlertRules::duration((int) $sum->offline_since->diffInMinutes(now())) : null,
                'version' => $label,
                'version_ok' => $baseline === '' || $label === null ? null : $label === $baseline,
                'uptime' => is_string($d['uptime'] ?? null) ? $d['uptime'] : null,
                'cpu' => is_numeric($d['cpu_usage'] ?? null) ? round((float) $d['cpu_usage']) : null,
                'mem' => is_numeric($d['mem_usage'] ?? null) ? round((float) $d['mem_usage']) : null,
                'gateways' => is_array($gws) && $gws ? $gwUp . '/' . count($gws) : null,
                'gateways_ok' => is_array($gws) ? $gwUp === count($gws) : null,
                'ids' => $this->idsLabel($ids),
                'ai' => isset($s['ai']) ? self::aiLabel($s['ai']) : null,
                'ai_pending' => (int) ($s['ai']['pending'] ?? 0),
                'components' => $s['components'] ?? null,
                'av' => $this->avLabel($av),
                'ids_age' => is_int($ia) ? $ia : null,
                'av_age' => is_int($aa) ? $aa : null,
                'backup' => $bk?->pulled_at ? $bk->pulled_at->diffForHumans(null, \Carbon\CarbonInterface::DIFF_ABSOLUTE) . ' ago' : ($bk ? $bk->status : 'none'),
                'backup_ok' => $bk && $bk->status === 'success',
                'summary_source' => $sum?->source ?? 'none',
                'summary_at' => $sum?->collected_at?->diffForHumans(),
                'checks' => $checks,
                'alerts' => $fa->count(),
                'worst' => $worst === null ? null : array_search($worst, FirewallAlert::SEVERITIES, true),
            ];
        }

        $top = function (array $m, int $n = 5) {
            uasort($m, fn ($a, $b) => $b['count'] <=> $a['count']);
            return collect(array_slice($m, 0, $n, true))->map(fn ($v, $k) => ['key' => (string) $k, 'name' => $v['name'] ?? (string) $k,
                'count' => $v['count'], 'units' => count($v['units']), 'unit_names' => implode(', ', array_keys($v['units'])), 'severity' => $v['severity'] ?? null])->values()->all();
        };

        $openUnacked = $alerts->whereNull('acknowledged_at');

        // 3.1: the same address at several units (IDS sources and failed-login sources together)
        $multi = [];
        foreach ([[$srcs, 'IDS alerts'], [$loginSrcs, 'failed logins']] as [$m, $what]) {
            foreach ($m as $ip => $v) {
                $multi[$ip] ??= ['ip' => (string) $ip, 'units' => [], 'what' => [], 'count' => 0];
                $multi[$ip]['units'] += $v['units'];
                $multi[$ip]['what'][$what] = true;
                $multi[$ip]['count'] += $v['count'];
            }
        }
        $multi = collect($multi)->filter(fn ($v) => count($v['units']) > 1)
            ->sortByDesc(fn ($v) => count($v['units']) * 1000000 + $v['count'])->take(6)
            ->map(fn ($v) => ['ip' => $v['ip'], 'sites' => count($v['units']), 'unit_names' => implode(', ', array_keys($v['units'])),
                'what' => implode(' and ', array_keys($v['what'])), 'count' => $v['count']])->values()->all();

        // 3.1: threats per day, last 7 days (stored by the 5-minute collector)
        $days = collect(range(6, 0))->map(fn ($i) => now()->subDays($i)->toDateString());
        $rows = \App\Models\FirewallDailyStat::whereIn('firewall_id', $fws->pluck('id'))->where('day', '>=', $days->first())
            ->selectRaw('day, sum(ids_total) ids, sum(ids_blocked) blocked, sum(av_detections) av, sum(failed_logins) logins')
            ->groupBy('day')->get()->keyBy(fn ($r) => \Illuminate\Support\Carbon::parse($r->day)->toDateString());
        $trend = $days->map(fn ($d) => ['day' => $d, 'label' => \Illuminate\Support\Carbon::parse($d)->format('D'),
            'ids' => (int) ($rows[$d]->ids ?? 0), 'blocked' => (int) ($rows[$d]->blocked ?? 0),
            'av' => (int) ($rows[$d]->av ?? 0), 'logins' => (int) ($rows[$d]->logins ?? 0), 'has' => isset($rows[$d])])->all();

        // 3.1: response - time to acknowledge (alerts first seen in the last 30 days), open alerts by age
        $acked = FirewallAlert::visibleTo($user)->whereIn('firewall_id', $fws->pluck('id'))->whereNotNull('acknowledged_at')
            ->where('first_seen_at', '>=', now()->subDays(30))->get(['first_seen_at', 'acknowledged_at']);
        $ackMin = $acked->count() ? (int) round($acked->avg(fn ($a) => max(0, $a->first_seen_at->diffInMinutes($a->acknowledged_at)))) : null;
        $age = ['hour' => 0, 'day' => 0, 'older' => 0];
        foreach ($openUnacked as $a) {
            $m = $a->first_seen_at ? $a->first_seen_at->diffInMinutes(now()) : 0;
            $age[$m < 60 ? 'hour' : ($m < 1440 ? 'day' : 'older')]++;
        }
        arsort($aiModels);

        return [
            'units' => $units,
            'total' => $fws->count(),
            'online' => $online,
            'offline' => $offline,
            'pending' => $pending,
            'needsSummary' => $needsSummary,
            'baseline' => $baseline,
            'counts' => [
                'critical' => $openUnacked->where('severity', 'critical')->count(),
                'high' => $openUnacked->where('severity', 'high')->count(),
                'warning' => $openUnacked->where('severity', 'warning')->count(),
                'acknowledged' => $alerts->count() - $openUnacked->count(),
            ],
            'alerts' => $alerts->map(fn (FirewallAlert $a) => [
                'id' => $a->id,
                'severity' => $a->severity,
                'category' => $a->category,
                'title' => $a->title,
                'detail' => $a->detail,
                'evidence' => $a->evidence ?? [],
                'advice' => $a->advice,
                'count' => $a->count,
                'unit' => $a->firewall?->name,
                'unit_url' => $a->firewall ? route('firewall.dashboard', $a->firewall) : null,
                'unit_alerts_url' => $a->firewall ? route('firewall.alerts', $a->firewall) : null,
                'ids_url' => $a->firewall && $a->category === 'ids' ? route('services.ids.index', $a->firewall) : null,
                'company' => $a->firewall?->company?->name,
                'company_id' => $a->firewall?->company_id,
                'first_seen' => $a->first_seen_at?->toDateTimeString(),
                'last_seen' => $a->last_seen_at?->diffForHumans(),
                'acknowledged' => $a->acknowledged_at !== null,
                'ack_by' => $a->acknowledgedBy?->name,
                'ack_at' => $a->acknowledged_at?->toDateTimeString(),
                'ack_comment' => $a->ack_comment,
                'ack_url' => route('alerts.acknowledge', $a),
                // 3.2: sources this alert names that may be blocked on its unit, and the blocks already in place
                'block_url' => route('alerts.block', $a),
                'block_ips' => \App\Services\DurgIpBlocker::candidates($a),
                'blocks' => \App\Models\FirewallIpBlock::active()->where('firewall_id', $a->firewall_id)
                    ->whereIn('ip', \App\Services\DurgIpBlocker::candidates($a) ?: ['-'])->with('createdBy')->get()
                    ->map(fn ($b) => \App\Http\Controllers\FirewallIpBlockController::row($b))->values()->all(),
                'can_block' => $a->firewall !== null && !$a->firewall->isMonitorTier(),
            ])->all(),
            'threat' => $threat,
            'hours' => $hours,
            'sigs' => $top($sigs),
            'sources' => $top($srcs),
            'av' => $top($avNames, 3),
            'loginSources' => $top($loginSrcs, 3),
            'apps' => $top($appNames, 5),
            'compliance' => $comp,
            'multiSite' => $multi,
            'trend' => $trend,
            'response' => ['ack_minutes' => $ackMin, 'acked_30d' => $acked->count(), 'open' => $openUnacked->count(), 'age' => $age],
            'aiFleet' => ['units' => $threat['ai_units'], 'pending' => $threat['ai_pending'], 'models' => $aiModels,
                'accuracy' => $aiAcc ? [min($aiAcc), max($aiAcc)] : null],
            'companies' => $companies,
            'companyId' => $user->isGlobalAdmin() ? $companyId : null,
        ];
    }

    private function idsLabel(?array $ids): ?string
    {
        if (!is_array($ids)) {
            return null;
        }
        if (($ids['enabled'] ?? null) === false) {
            return 'off';
        }
        if (($ids['running'] ?? null) === false) {
            return 'stopped';
        }
        return strtoupper($ids['mode'] ?? 'on');
    }

    private function avLabel(?array $av): ?string
    {
        if (!is_array($av)) {
            return null;
        }
        $on = ($av['clamav_enabled'] ?? false) || ($av['cicap_enabled'] ?? false);
        if (!$on) {
            return 'off';
        }
        return ($av['clamav_running'] ?? false) ? 'on' : 'stopped';
    }

    /** 3.1: "on · language model · 94 %" when the unit reports a model and the rule-assistant accuracy
     *  (3.2.0-rc9: the model is never named - functional name only, as on DURG-FW) */
    /** 3.2.0-rc9: what DURG-CMS stores and shows for a unit's model - "DURG AI language model (<sha256 prefix>)",
     *  never the third-party model name that units up to DURG-FW 4.0.40 (AI module 0.4.2) report */
    public static function aiModelName(?string $status, ?string $sha = null): ?string
    {
        if ($status === null || trim($status) === '') {
            return null;
        }
        if (stripos($status, 'none') === 0) {
            return 'none loaded';
        }
        if (str_starts_with($status, 'DURG AI language model')) {
            return substr($status, 0, 60);
        }

        return 'DURG AI language model'.($sha && preg_match('/^[0-9a-f]{12}/', $sha, $m) ? ' ('.$m[0].')' : '');
    }

    public static function aiLabel(array $ai): string
    {
        if (! ($ai['enabled'] ?? false)) {
            return ($ai['installed'] ?? false) ? 'off' : 'n/a';
        }
        $parts = ['on'];
        if ((! empty($ai['model']) && ! str_starts_with((string) $ai['model'], 'none')) || ($ai['llm'] ?? false)) {
            $parts[] = 'language model';
        }
        $acc = $ai['accuracy'] ?? null;
        if (is_array($acc) && ($acc['total'] ?? 0) > 0) {
            $parts[] = (int) round(100 * $acc['passed'] / $acc['total']) . ' %';
        }
        return implode(' · ', $parts);
    }
}
