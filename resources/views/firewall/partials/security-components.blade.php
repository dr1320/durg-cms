{{--
    DURG-CMS 3.2.0-rc12: "Security components" of one firewall, in place of the raw package list (which was blank:
    its fields did not match the unit's answer, and it showed package names). Functional names only, read from the
    security summary DURG-CMS collects every 5 minutes (no extra call to the firewall).
    $summary: App\Models\FirewallSummary|null
--}}
@php
    $d = is_array($summary?->data ?? null) ? $summary->data : [];
    $comp = $d['components'] ?? [];
    $ageDays = function (?string $date) {
        if (!$date) { return null; }
        try { return (int) \Illuminate\Support\Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay()); } catch (\Throwable $e) { return null; }
    };
    $rows = [];
    if ($d) {
        // intrusion detection
        $ids = $d['ids'] ?? [];
        $profile = (string) ($comp['ids'] ?? (($ids['enabled'] ?? false) ? 'on' : 'off'));
        $idsAge = $ageDays($ids['rules_date'] ?? null);
        if (!($ids['enabled'] ?? false)) {
            $rows[] = ['Intrusion detection', 'off', 'Profile: ' . $profile, 'off'];
        } else {
            $rows[] = ['Intrusion detection', ($ids['running'] ?? false) ? (($ids['mode'] ?? '') === 'ips' ? 'prevent (inline)' : 'detect') : 'not running',
                'Profile: ' . $profile . ($ids['rules_date'] ?? null ? ' · signatures ' . $ids['rules_date'] . ($idsAge !== null ? " ({$idsAge} d)" : '') : ''),
                !($ids['running'] ?? false) ? 'bad' : (($idsAge ?? 0) > 30 ? 'bad' : (($idsAge ?? 0) > 7 ? 'warn' : 'ok'))];
        }
        // application detection
        $appsOn = ($comp['apps'] ?? '0') === '1';
        $rows[] = ['Application detection', $appsOn ? 'on' : 'off',
            $appsOn ? (int) ($d['apps']['total'] ?? 0) . ' detections (24 h)' : 'needs intrusion detection', $appsOn ? 'ok' : 'off'];
        // antivirus
        $av = $d['av'] ?? [];
        if (!($av['clamav_enabled'] ?? false)) {
            $rows[] = ['Antivirus (files and web proxy)', 'off', '', 'off'];
        } else {
            $avRun = ($av['clamav_running'] ?? false);
            $proxyScan = ($av['cicap_enabled'] ?? false) ? (($av['cicap_running'] ?? false) ? 'web proxy scanning on' : 'web proxy scanning stopped') : 'web proxy scanning off';
            $avAge = $av['db_age_days'] ?? $ageDays($av['db_date'] ?? null);
            $rows[] = ['Antivirus (files and web proxy)', $avRun ? 'running' : 'not running',
                $proxyScan . ($av['db_date'] ?? null ? ' · signatures ' . $av['db_date'] . ($avAge !== null ? " ({$avAge} d)" : '') : ''),
                !$avRun || (($av['cicap_enabled'] ?? false) && !($av['cicap_running'] ?? false)) ? 'bad' : (($avAge ?? 0) > 30 ? 'bad' : (($avAge ?? 0) > 7 ? 'warn' : 'ok'))];
        }
        // AI assistant
        $ai = $d['ai'] ?? [];
        $rows[] = ['AI assistant', \App\Services\DurgFleetDashboard::aiLabel($ai),
            ($ai['enabled'] ?? false) ? (int) ($ai['pending'] ?? 0) . ' findings waiting' . ((int) ($ai['active_blocks'] ?? 0) ? ' · ' . (int) $ai['active_blocks'] . ' active blocks' : '') : '',
            ($ai['enabled'] ?? false) ? 'ok' : 'off'];
        // file integrity
        $g = $d['integrity'] ?? null;
        if (is_array($g)) {
            if (($g['baseline'] ?? null) === false) {
                $rows[] = ['File integrity', 'no baseline', 'record one on the unit', 'warn'];
            } elseif (($g['result'] ?? '') === 'changed') {
                $rows[] = ['File integrity', (int) ($g['changed_count'] ?? 0) . ' system files changed', 'see Alerts', 'bad'];
            } elseif (($g['result'] ?? '') === 'package_changes') {
                $rows[] = ['File integrity', 'differences after a package change', 'accept on the unit if planned', 'warn'];
            } else {
                $rows[] = ['File integrity', 'unchanged', '', 'ok'];
            }
        }
        // web GUI certificate, disk
        if (isset($d['cert']['gui_days_left'])) {
            $dl = (int) $d['cert']['gui_days_left'];
            $rows[] = ['Web GUI certificate', $dl < 0 ? 'expired' : "valid {$dl} more days", '', $dl < 0 ? 'bad' : ($dl <= 7 ? 'bad' : ($dl <= 30 ? 'warn' : 'ok'))];
        }
        $diskMax = collect($d['disk'] ?? [])->max('used_pct');
        if ($diskMax !== null) {
            $rows[] = ['Disk', $diskMax . ' % used (fullest file system)', '', $diskMax >= 90 ? 'bad' : ($diskMax >= 80 ? 'warn' : 'ok')];
        }
    }
    $pill = ['ok' => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300', 'warn' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
             'bad' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300', 'off' => 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'];
    $pillText = ['ok' => 'OK', 'warn' => 'Check', 'bad' => 'Attention', 'off' => 'Off'];
@endphp
<div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg mb-6">
    <div class="p-6 text-gray-900 dark:text-gray-100">
        <div class="flex flex-wrap justify-between items-baseline gap-2 mb-4">
            <h3 class="text-xl font-semibold">Security components</h3>
            <span class="text-xs text-gray-500 dark:text-gray-400">
                @if($summary?->collected_at)
                    as reported {{ $summary->collected_at->diffForHumans() }}
                    @if($summary->offline_since)
                        · unit offline since {{ $summary->offline_since->diffForHumans() }}, last known values
                    @endif
                @endif
            </span>
        </div>
        @if(!$rows)
            <p class="text-sm text-gray-500 dark:text-gray-400 italic">No report from this unit yet. DURG-CMS reads it every 5 minutes.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-gray-500 dark:text-gray-400">
                        <tr><th class="px-3 py-2">Component</th><th class="px-3 py-2">State</th><th class="px-3 py-2">Details</th><th class="px-3 py-2 text-center">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($rows as [$name, $state, $detail, $level])
                            <tr>
                                <td class="px-3 py-2 font-medium">{{ $name }}</td>
                                <td class="px-3 py-2">{{ $state }}</td>
                                <td class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ $detail }}</td>
                                <td class="px-3 py-2 text-center"><span class="px-2 py-0.5 rounded text-xs font-semibold {{ $pill[$level] }}">{{ $pillText[$level] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
            Installed software of the unit: <a class="underline" href="{{ route('system.package_manager.index', $firewall) }}">System › Plugins &amp; Packages</a>.
        </p>
    </div>
</div>
