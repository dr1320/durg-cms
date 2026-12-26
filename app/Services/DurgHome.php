<?php

namespace App\Services;

use App\Models\FirewallAlert;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * DURG-CMS 3.1 home page: security posture score (with the reasons), fleet at a glance, a daily briefing
 * written from the fleet data, top risks, sites and the last 24 hours. Everything comes from data the CMS
 * already holds (fleet dashboard, alerts, audit trail); nothing is sent anywhere.
 */
class DurgHome
{
    /** controls of the compliance score: key => label */
    public const CONTROLS = ['fw' => 'firmware on baseline', 'integrity' => 'file integrity clean', 'backup' => 'configuration backup current',
        'cert' => 'certificate valid > 30 days', 'ids' => 'IDS/IPS running', 'sig' => 'signatures current'];

    public function __construct(private DurgFleetDashboard $fleet)
    {
    }

    public function build(User $user, ?Carbon $now = null): array
    {
        $now ??= now();
        $f = $this->fleet->build($user);
        $posture = self::posture($f);
        $scopeKey = $user->isGlobalAdmin() ? 'all' : 'c' . (int) $user->company_id;
        $history = $this->recordPosture($scopeKey, $posture['score'], $now);
        $audit = $user->isGlobalAdmin() ? self::auditSince($now->copy()->subDay()) : [];

        return [
            'f' => $f,
            'now' => $now,
            'greeting' => self::greeting($now),
            'lastLogin' => self::previousLogin($user),
            'posture' => $posture,
            'postureDelta' => self::delta($history, $posture['score'], $now),
            'briefing' => self::briefing($f, $audit, $now),
            'risks' => collect($f['alerts'])->whereIn('severity', ['critical', 'high'])->where('acknowledged', false)->take(5)->values()->all(),
            'sites' => self::sites($f['units']),
            'timeline' => self::timeline($user, $f, $audit, $now),
        ];
    }

    /** 0-100 with the deductions that explain it */
    public static function posture(array $f): array
    {
        if (($f['total'] ?? 0) === 0) {
            return ['score' => null, 'reasons' => []];
        }
        $r = [];
        $crit = $f['counts']['critical'];
        $high = $f['counts']['high'];
        if ($crit) {
            $r[] = ['points' => min(40, 10 * $crit), 'text' => "{$crit} critical alert" . ($crit === 1 ? '' : 's') . ' open'];
        }
        if ($high) {
            $r[] = ['points' => min(15, 3 * $high), 'text' => "{$high} high alert" . ($high === 1 ? '' : 's') . ' open'];
        }
        if ($f['offline']) {
            $r[] = ['points' => (int) round(20 * $f['offline'] / $f['total']), 'text' => "{$f['offline']} of {$f['total']} units offline"];
        }
        foreach (self::CONTROLS as $k => $label) {
            [$ok, $n] = $f['compliance'][$k] ?? [0, 0];
            if ($n > 0 && $ok < $n) {
                $r[] = ['points' => (int) round(5 * ($n - $ok) / $n), 'text' => ($n - $ok) . " unit" . ($n - $ok === 1 ? '' : 's') . " without {$label}"];
            }
        }
        $r = array_values(array_filter($r, fn ($x) => $x['points'] > 0));
        usort($r, fn ($a, $b) => $b['points'] <=> $a['points']);

        return ['score' => max(0, 100 - array_sum(array_column($r, 'points'))), 'reasons' => $r];
    }

    /** one value per day and scope, 30 days kept */
    private function recordPosture(string $scope, ?int $score, Carbon $now): array
    {
        $key = 'durg_posture_history_' . $scope;
        $h = json_decode((string) SystemSetting::where('key', $key)->value('value'), true) ?: [];
        if ($score !== null) {
            $h[$now->toDateString()] = $score;
            ksort($h);
            $h = array_slice($h, -30, null, true);
            SystemSetting::updateOrCreate(['key' => $key], ['value' => json_encode($h)]);
        }

        return $h;
    }

    public static function delta(array $history, ?int $score, Carbon $now): ?array
    {
        if ($score === null) {
            return null;
        }
        $old = null;
        foreach ($history as $d => $v) {
            if ($d <= $now->copy()->subDays(7)->toDateString()) {
                $old = [$d, $v];
            }
        }
        if (! $old) {
            $first = array_key_first($history);
            if ($first === null || $first === $now->toDateString()) {
                return null;
            }
            $old = [$first, $history[$first]];
        }

        return ['points' => $score - (int) $old[1], 'days' => (int) Carbon::parse($old[0])->diffInDays($now->copy()->startOfDay())];
    }

    public static function greeting(Carbon $now): string
    {
        $h = (int) $now->copy()->timezone(config('app.timezone'))->format('G');

        return $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening');
    }

    /** the sign-in before the current one, and failed sign-ins for this account since then (audit trail) */
    public static function previousLogin(User $user): ?array
    {
        $logins = [];
        $failed = [];
        foreach (self::auditSince(now()->subDays(30)) as $e) {
            if (($e['event'] ?? '') === 'login' && (int) ($e['uid'] ?? 0) === (int) $user->getKey()) {
                $logins[] = $e;
            } elseif (($e['event'] ?? '') === 'login_failed' && strcasecmp((string) ($e['email'] ?? ''), (string) $user->email) === 0) {
                $failed[] = $e;
            }
        }
        if (count($logins) < 2) {
            return null;
        }
        $prev = $logins[count($logins) - 2];
        $since = $prev['ts'];

        return ['at' => Carbon::parse($since), 'ip' => $prev['ip'] ?? null,
            'failed' => count(array_filter($failed, fn ($e) => ($e['ts'] ?? '') > $since))];
    }

    /** audit events (JSON lines) since $since, oldest first; at most 5000 */
    public static function auditSince(Carbon $since): array
    {
        $out = [];
        $since = $since->copy()->utc();
        $isoSince = $since->format('Y-m-d\TH:i:s\Z');
        // files are named by the local date: look one day either side of the UTC range
        for ($d = $since->copy()->subDay()->startOfDay(), $end = now()->utc()->addDay(); $d->lte($end); $d->addDay()) {
            $file = storage_path('logs/audit-' . $d->format('Y-m-d') . '.log');
            if (! is_readable($file) || filesize($file) > 64 * 1024 * 1024) {
                continue;
            }
            foreach (new \SplFileObject($file) as $line) {
                if ($line === '' || ! str_contains($line, '"event"')) {
                    continue;
                }
                $j = json_decode($line, true);
                $c = is_array($j['context'] ?? null) ? $j['context'] : (is_array($j) ? $j : []);
                if (($c['ts'] ?? '') >= $isoSince) {
                    $out[] = $c;
                }
            }
        }

        return array_slice($out, -5000);
    }

    private static function names(array $list, int $max = 3): string
    {
        $more = count($list) - $max;
        $list = array_slice($list, 0, $max);
        $s = count($list) > 1 ? implode(', ', array_slice($list, 0, -1)) . ' and ' . end($list) : (string) ($list[0] ?? '');

        return $more > 0 ? $s . " and {$more} more" : $s;
    }

    /** short sentences, most important first */
    public static function briefing(array $f, array $audit, Carbon $now): array
    {
        $b = [];
        $off = array_values(array_filter($f['units'], fn ($u) => $u['state'] === 'offline'));
        if ($off) {
            $b[] = ['level' => 'critical', 'text' => self::names(array_column($off, 'name')) . (count($off) === 1 ? ' is' : ' are') . ' offline'
                . (($off[0]['offline_for'] ?? null) ? ' (' . $off[0]['offline_for'] . ')' : '') . '.'];
        }
        if ($f['counts']['critical']) {
            $b[] = ['level' => 'critical', 'text' => $f['counts']['critical'] . ' critical alert' . ($f['counts']['critical'] === 1 ? ' is' : 's are') . ' open and not acknowledged.'];
        }
        foreach (array_slice($f['multiSite'] ?? [], 0, 2) as $m) {
            $b[] = ['level' => 'high', 'text' => "The address {$m['ip']} appears at {$m['sites']} units ({$m['what']}): {$m['unit_names']}."];
        }
        $oldSig = array_filter($f['units'], fn ($u) => ($u['checks']['sig'] ?? null) === false);
        if ($oldSig) {
            $b[] = ['level' => 'warning', 'text' => count($oldSig) . (count($oldSig) === 1 ? ' unit has' : ' units have') . ' IDS or antivirus signatures older than 7 days.'];
        }
        $cert = array_filter($f['units'], fn ($u) => ($u['checks']['cert'] ?? null) === false);
        if ($cert) {
            $b[] = ['level' => 'warning', 'text' => 'The web certificate of ' . self::names(array_column($cert, 'name')) . ' expires within 30 days.'];
        }
        $tz = config('app.timezone');
        $late = array_filter($audit, function ($e) use ($tz) {
            if (($e['event'] ?? '') !== 'change') {
                return false;
            }
            $h = (int) Carbon::parse($e['ts'])->timezone($tz)->format('G');

            return $h < 8 || $h >= 20;
        });
        if ($late) {
            $who = array_values(array_unique(array_filter(array_column($late, 'user'))));
            $b[] = ['level' => 'warning', 'text' => count($late) . ' change' . (count($late) === 1 ? ' was' : 's were') . ' made in DURG-CMS between 20:00 and 08:00' . ($who ? ' by ' . self::names($who, 2) : '') . '.'];
        }
        $fails = array_filter($audit, fn ($e) => in_array($e['event'] ?? '', ['login_failed', 'login_captcha_failed', 'lockout'], true));
        if (count($fails) >= 5) {
            $ips = array_unique(array_filter(array_column($fails, 'ip')));
            $b[] = ['level' => 'warning', 'text' => count($fails) . ' failed sign-ins to DURG-CMS in 24 hours from ' . count($ips) . ' address' . (count($ips) === 1 ? '' : 'es') . '.'];
        }
        if (($f['threat']['ids_blocked'] ?? 0) > 0) {
            $b[] = ['level' => 'info', 'text' => number_format($f['threat']['ids_blocked']) . ' attacks were blocked by IPS in the last 24 hours on ' . $f['threat']['ids_units'] . ' unit' . ($f['threat']['ids_units'] === 1 ? '' : 's') . '.'];
        }
        if (! $b) {
            $b[] = ['level' => 'ok', 'text' => $f['total'] ? 'Nothing needs attention: all units answer and no critical or high alerts are open.' : 'No firewalls are enrolled yet.'];
        }

        return $b;
    }

    /** units grouped by company (site), worst state first */
    public static function sites(array $units): array
    {
        $rank = ['offline' => 0, 'critical' => 1, 'high' => 2, 'warning' => 3, 'ok' => 4, 'pending' => 5];
        $sites = [];
        foreach ($units as $u) {
            $st = $u['state'] === 'offline' ? 'offline' : ($u['state'] === 'pending' ? 'pending' : ($u['worst'] ?? 'ok'));
            $c = $u['company'] ?? '—';
            $sites[$c] ??= ['name' => $c, 'units' => [], 'worst' => 'pending'];
            $sites[$c]['units'][] = ['name' => $u['name'], 'url' => $u['url'], 'state' => $st, 'alerts' => $u['alerts']];
            if ($rank[$st] < $rank[$sites[$c]['worst']]) {
                $sites[$c]['worst'] = $st;
            }
        }
        uasort($sites, fn ($a, $b) => [$rank[$a['worst']], $a['name']] <=> [$rank[$b['worst']], $b['name']]);

        return array_values($sites);
    }

    /** alerts raised and resolved, CMS sign-ins and changes - newest first, 40 at most */
    public static function timeline(User $user, array $f, array $audit, Carbon $now): array
    {
        $ev = [];
        $ids = array_column($f['units'], 'id');
        $alerts = FirewallAlert::with('firewall')->visibleTo($user)->whereIn('firewall_id', $ids)
            ->where(fn ($q) => $q->where('first_seen_at', '>=', $now->copy()->subDay())->orWhere('resolved_at', '>=', $now->copy()->subDay()))
            ->orderByDesc('last_seen_at')->limit(60)->get();
        foreach ($alerts as $a) {
            if ($a->first_seen_at && $a->first_seen_at->gte($now->copy()->subDay())) {
                $ev[] = ['at' => $a->first_seen_at, 'kind' => 'alert', 'level' => $a->severity, 'text' => $a->title, 'unit' => $a->firewall?->name];
            }
            if ($a->resolved_at && $a->resolved_at->gte($now->copy()->subDay())) {
                $ev[] = ['at' => $a->resolved_at, 'kind' => 'alert', 'level' => 'ok', 'text' => 'Resolved: ' . $a->title, 'unit' => $a->firewall?->name];
            }
        }
        foreach ($audit as $e) {
            $k = $e['event'] ?? '';
            if ($k === 'login') {
                $ev[] = ['at' => Carbon::parse($e['ts']), 'kind' => 'login', 'level' => 'info', 'text' => ($e['user'] ?? '?') . ' signed in from ' . ($e['ip'] ?? '?'), 'unit' => null];
            } elseif (in_array($k, ['login_failed', 'lockout'], true)) {
                $ev[] = ['at' => Carbon::parse($e['ts']), 'kind' => 'login', 'level' => 'warning',
                    'text' => ($k === 'lockout' ? 'Sign-in locked for ' : 'Failed sign-in for ') . ($e['email'] ?? $e['user'] ?? '?') . ' from ' . ($e['ip'] ?? '?'), 'unit' => null];
            } elseif ($k === 'change') {
                $ev[] = ['at' => Carbon::parse($e['ts']), 'kind' => 'change', 'level' => 'info',
                    'text' => ($e['user'] ?? '?') . ': ' . str_replace(['.', '_'], [' › ', ' '], (string) ($e['route'] ?? $e['path'] ?? 'change')), 'unit' => null];
            }
        }
        usort($ev, fn ($a, $b) => $b['at'] <=> $a['at']);

        return array_slice($ev, 0, 40);
    }
}
