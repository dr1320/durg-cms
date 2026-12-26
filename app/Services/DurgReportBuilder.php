<?php

namespace App\Services;

use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallDailyStat;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * DURG-CMS 3.0.0: the security report (fleet, one company or one firewall) for 1, 7 or 30 days.
 *
 * Sources: the alert history (firewall_alerts: exact), the daily figures (firewall_daily_stats: the
 * 24-hour summary of the last collection of each day, so a period is the sum of its days), the current
 * state (DurgFleetDashboard), and the audit trail (acknowledgements and application changes).
 */
class DurgReportBuilder
{
    public const PERIODS = [1 => 'Last 24 hours', 7 => 'Last 7 days', 30 => 'Last 30 days'];

    public function build(User $user, int $days, ?Firewall $firewall = null, ?int $companyId = null): array
    {
        $days = array_key_exists($days, self::PERIODS) ? $days : 7;
        $end = now();
        $start = $end->copy()->subDays($days);

        $q = Firewall::with('company')->orderBy('name');
        if (!$user->isGlobalAdmin()) {
            $q->where('company_id', $user->company_id);
        } elseif ($companyId) {
            $q->where('company_id', $companyId);
        }
        if ($firewall) {
            $q->whereKey($firewall->id);
        }
        $fws = $q->get();
        $ids = $fws->pluck('id');

        // the current state of these units (tiles, compliance, freshness, inventory)
        $now = app(DurgFleetDashboard::class)->build($user, $user->isGlobalAdmin() ? $companyId : null);
        $units = collect($now['units'])->whereIn('id', $ids->all())->values();

        // alerts that were open at any time in the period
        $alerts = FirewallAlert::with(['firewall', 'acknowledgedBy'])->whereIn('firewall_id', $ids)
            ->where('first_seen_at', '<=', $end)
            ->where(fn ($w) => $w->whereNull('resolved_at')->orWhere('resolved_at', '>=', $start))
            ->get()
            ->sortBy([fn ($a, $b) => FirewallAlert::SEVERITIES[$a->severity] <=> FirewallAlert::SEVERITIES[$b->severity],
                fn ($a, $b) => $b->last_seen_at <=> $a->last_seen_at])->values();

        $stats = FirewallDailyStat::whereIn('firewall_id', $ids)->where('day', '>=', $start->toDateString())->get();
        $sum = fn ($k) => (int) $stats->sum($k);
        $merge = function (string $key, string $label, int $n = 10) use ($stats, $fws) {
            $m = [];
            foreach ($stats as $s) {
                foreach (($s->top[$key] ?? []) as $x) {
                    $name = (string) ($x[$label] ?? '');
                    if ($name === '') {
                        continue;
                    }
                    $m[$name] ??= ['name' => $name, 'count' => 0, 'units' => [], 'extra' => $x['category'] ?? ($x['sid'] ?? null)];
                    $m[$name]['count'] += (int) ($x['count'] ?? 0);
                    $m[$name]['units'][$fws->firstWhere('id', $s->firewall_id)?->name ?? '?'] = true;
                }
            }
            uasort($m, fn ($a, $b) => $b['count'] <=> $a['count']);
            return array_map(fn ($v) => $v + ['unit_count' => count($v['units']), 'unit_names' => implode(', ', array_keys($v['units']))], array_values(array_slice($m, 0, $n)));
        };

        $minutes = $days * 1440;
        $availability = $fws->map(function (Firewall $fw) use ($stats, $minutes) {
            $off = (int) $stats->where('firewall_id', $fw->id)->sum('offline_minutes');
            return ['unit' => $fw->name, 'offline_minutes' => $off, 'uptime_pct' => round(max(0, 100 - $off * 100 / $minutes), 2)];
        })->values()->all();

        return [
            'title' => $firewall ? 'Security report: ' . $firewall->name : ($companyId && $fws->first() ? 'Security report: ' . $fws->first()->company?->name : 'Security report: all units'),
            'scope' => $firewall ? 'firewall' : ($companyId ? 'company' : 'fleet'),
            'firewall' => $firewall,
            'days' => $days,
            'period_label' => self::PERIODS[$days],
            'start' => $start,
            'end' => $end,
            'generated_by' => $user->name,
            'unit_count' => $fws->count(),
            'units' => $units->all(),
            'baseline' => $now['baseline'],
            'compliance' => $now['compliance'],
            'counts' => [
                'critical' => $alerts->where('severity', 'critical')->count(),
                'high' => $alerts->where('severity', 'high')->count(),
                'warning' => $alerts->where('severity', 'warning')->count(),
                'open' => $alerts->whereNull('resolved_at')->count(),
                'resolved' => $alerts->whereNotNull('resolved_at')->count(),
                'acknowledged' => $alerts->whereNotNull('acknowledged_at')->count(),
            ],
            'by_category' => $alerts->groupBy('category')->map->count()->sortDesc()->all(),
            'alerts' => $alerts->take(200)->map(fn (FirewallAlert $a) => [
                'severity' => $a->severity, 'category' => $a->category, 'title' => $a->title, 'unit' => $a->firewall?->name,
                'detail' => $a->detail, 'count' => $a->count,
                'first_seen' => $a->first_seen_at?->toDateTimeString(), 'last_seen' => $a->last_seen_at?->toDateTimeString(),
                'resolved' => $a->resolved_at?->toDateTimeString(),
                'ack' => $a->acknowledged_at ? trim(($a->acknowledgedBy?->name ?? '?') . ' ' . $a->acknowledged_at->toDateTimeString()) : null,
                'ack_comment' => $a->ack_comment,
            ])->all(),
            'threats' => [
                'ids_total' => $sum('ids_total'), 'ids_high' => $sum('ids_high'), 'ids_blocked' => $sum('ids_blocked'),
                'apps_total' => $sum('apps_total'), 'apps_blocked' => $sum('apps_blocked'),
                'av' => $sum('av_detections'), 'logins' => $sum('failed_logins'),
                'days_with_data' => $stats->pluck('day')->map(fn ($d) => $d->toDateString())->unique()->count(),
            ],
            'top_signatures' => $merge('signatures', 'signature'),
            'top_sources' => $merge('sources', 'ip'),
            'top_apps' => $merge('apps', 'app'),
            'top_av' => $merge('av', 'name', 5),
            'top_logins' => $merge('logins', 'ip', 5),
            'availability' => $availability,
            'audit' => $this->audit($start, $fws->pluck('name')->all()),
        ];
    }

    /** acknowledgements and application changes of these units in the period, from the audit trail */
    private function audit(Carbon $start, array $names): array
    {
        $out = [];
        $events = ['alert.acknowledge', 'alert.unacknowledge', 'ids.application'];
        for ($d = $start->copy()->startOfDay(); $d->lte(now()); $d->addDay()) {
            $f = storage_path('logs/audit-' . $d->format('Y-m-d') . '.log');
            if (!is_file($f)) {
                continue;
            }
            foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
                $j = json_decode(preg_replace('/^[^{]*/', '', $l), true);
                $c = is_array($j) ? ($j['context'] ?? $j) : null;
                if (!is_array($c) || !in_array($c['event'] ?? '', $events, true) || !in_array($c['firewall'] ?? '', $names, true)) {
                    continue;
                }
                if (($t = strtotime($c['ts'] ?? '')) === false || $t < $start->timestamp) {
                    continue;
                }
                $out[] = ['time' => Carbon::createFromTimestamp($t)->setTimezone(config('app.timezone'))->toDateTimeString(),
                    'event' => $c['event'], 'unit' => $c['firewall'], 'user' => $c['user'] ?? null, 'role' => $c['role'] ?? null,
                    'what' => trim(($c['rule'] ?? $c['app'] ?? '') . ' ' . ($c['mode'] ?? '') . ' ' . ($c['severity'] ?? '')),
                    'comment' => $c['comment'] ?? null];
                if (count($out) >= 200) {
                    break 2;
                }
            }
        }
        return $out;
    }

    /** the report as CSV rows (formula-safe) */
    public static function csv(array $r): string
    {
        $rows = [['section', 'item', 'value', 'unit', 'detail']];
        $rows[] = ['report', 'title', $r['title'], '', ''];
        $rows[] = ['report', 'period', $r['period_label'], '', $r['start']->toDateTimeString() . ' - ' . $r['end']->toDateTimeString()];
        foreach ($r['counts'] as $k => $v) {
            $rows[] = ['alerts', $k, $v, '', ''];
        }
        foreach ($r['threats'] as $k => $v) {
            $rows[] = ['threats', $k, $v, '', ''];
        }
        foreach ($r['alerts'] as $a) {
            $rows[] = ['alert', $a['severity'] . ' ' . $a['title'], $a['count'], $a['unit'], trim(($a['resolved'] ? 'resolved ' . $a['resolved'] : 'open') . ($a['ack'] ? '; acknowledged ' . $a['ack'] . ($a['ack_comment'] ? ': ' . $a['ack_comment'] : '') : ''))];
        }
        foreach (['top_signatures' => 'ids_signature', 'top_sources' => 'ids_source', 'top_apps' => 'application', 'top_av' => 'antivirus', 'top_logins' => 'login_source'] as $k => $sec) {
            foreach ($r[$k] as $x) {
                $rows[] = [$sec, $x['name'], $x['count'], $x['unit_names'], (string) ($x['extra'] ?? '')];
            }
        }
        foreach ($r['availability'] as $x) {
            $rows[] = ['availability', 'uptime_pct', $x['uptime_pct'], $x['unit'], $x['offline_minutes'] . ' min offline'];
        }
        foreach ($r['units'] as $u) {
            $rows[] = ['unit', $u['name'], $u['state'], $u['company'] ?? '', 'firmware ' . ($u['version'] ?? '-') . ', IDS ' . ($u['ids'] ?? '-') . ', AV ' . ($u['av'] ?? '-')];
        }
        foreach ($r['audit'] as $x) {
            $rows[] = ['audit', $x['event'], $x['what'], $x['unit'], trim(($x['time'] ?? '') . ' ' . ($x['comment'] ?? ''))];
        }
        $esc = function ($v) {
            $v = (string) $v;
            if (preg_match('/^[=+\-@\t\r]/', $v)) {
                $v = "'" . $v;                                    // no formulas in spreadsheets
            }
            return '"' . str_replace('"', '""', $v) . '"';
        };
        return implode("\r\n", array_map(fn ($row) => implode(',', array_map($esc, $row)), $rows)) . "\r\n";
    }
}
