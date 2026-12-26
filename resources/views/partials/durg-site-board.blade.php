{{--
    DURG-CMS site status board (2.6.5): replaces the world map, which needs map tiles from the
    internet and shows nothing useful on an air-gapped network. One tile per firewall, grouped by
    company, problems first: reachability (last status check), DURG-FW release (flagged when it
    differs from the release most of the fleet runs), age of the last configuration backup, and
    how the CMS trusts the firewall's certificate (key pin / fleet CA).
    Input: $firewalls (collection of App\Models\Firewall, company and configBackup loaded or lazy).
    Optional: $boardTitle, $boardGroup (false = no company grouping).
--}}
@php
    $boardGroup = $boardGroup ?? true;
    $now = now();
    $tiles = [];
    foreach ($firewalls as $fw) {
        $c = \Illuminate\Support\Facades\Cache::get('firewall_status_' . $fw->id);
        $online = is_array($c) && array_key_exists('online', $c) ? (bool) $c['online'] : null;
        $flat = is_array($c['data'] ?? null) ? $c['data'] : [];
        $seen = isset($c['updated_at']) ? \Illuminate\Support\Carbon::parse($c['updated_at']) : null;
        $bk = $fw->configBackup;
        $bkAt = ($bk && $bk->status === 'success' && $bk->pulled_at) ? $bk->pulled_at : null;
        $bkDays = $bkAt ? (int) floor($bkAt->diffInHours($now) / 24) : null;
        $tiles[] = [
            'id'       => $fw->id,
            'name'     => $fw->name,
            'company'  => $fw->company->name ?? '-',
            'address'  => $fw->address,
            'online'   => $online,
            'seen'     => $seen,
            'version'  => (string) ($flat['product_version'] ?? $flat['version'] ?? ''),
            'bkAt'     => $bkAt,
            'bkDays'   => $bkDays,
            'bkFailed' => $bk && $bk->status === 'failed',
            'tier'     => $fw->durg_tier,
            'site'     => $fw->durg_site_id,
            'expires'  => $fw->durg_api_user_expires,
            'trust'    => !empty($fw->tls_public_key_pin) ? 'key pin'
                          : (config('services.firewall.ca_bundle') ? 'fleet CA' : 'not pinned'),
            'url'      => route('firewall.dashboard', $fw),
        ];
    }
    // the expected release: the baseline set with "durgctl baseline", else the release most firewalls run
    $baseline = \App\Models\SystemSetting::where('key', 'durg_baseline_release')->value('value');
    $versions = array_count_values(array_filter(array_column($tiles, 'version')));
    arsort($versions);
    $fleetVersion = $baseline ?: ($versions ? array_key_first($versions) : null);
    foreach ($tiles as &$t) {
        $t['versionDiffers'] = $fleetVersion && $t['version'] !== '' && $t['version'] !== $fleetVersion;
        $t['backupOverdue']  = $t['bkDays'] === null || $t['bkDays'] > 7;
        $t['expiresDays']    = $t['expires'] ? (int) floor($now->copy()->startOfDay()->diffInDays($t['expires']->copy()->startOfDay(), false)) : null;
        $t['expiring']       = $t['expiresDays'] !== null && $t['expiresDays'] <= 30;
        $problems = [];
        if ($t['online'] === false) $problems[] = 'offline';
        if ($t['online'] === null) $problems[] = 'unknown';
        if ($t['versionDiffers']) $problems[] = 'version';
        if ($t['backupOverdue']) $problems[] = 'backup';
        if ($t['trust'] === 'not pinned') $problems[] = 'trust';
        if ($t['expiring']) $problems[] = 'expiring';
        $t['problems'] = $problems;
        $t['severity'] = $t['online'] === false ? 3 : (count($problems) ? 2 : 1);
    }
    unset($t);
    usort($tiles, fn ($a, $b) => [$a['company'], -$a['severity'], $a['name']] <=> [$b['company'], -$b['severity'], $b['name']]);
    $groups = $boardGroup ? collect($tiles)->groupBy('company') : collect(['' => $tiles]);
    $count = fn ($k) => count(array_filter($tiles, fn ($t) => in_array($k, $t['problems'], true)));
    $summary = [
        'all'     => count($tiles),
        'online'  => count(array_filter($tiles, fn ($t) => $t['online'] === true)),
        'offline' => $count('offline'),
        'version' => $count('version'),
        'backup'  => $count('backup'),
        'trust'   => $count('trust'),
        'expiring' => $count('expiring'),
    ];
@endphp
<div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 h-full" x-data="{ f: 'all' }">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $boardTitle ?? __('Site status') }}</h3>
        <div class="flex flex-wrap gap-1 text-xs">
            @foreach ([
                'all' => __('All') . ' ' . $summary['all'],
                'offline' => __('Offline') . ' ' . $summary['offline'],
                'version' => __('Other release') . ' ' . $summary['version'],
                'backup' => __('Backup overdue') . ' ' . $summary['backup'],
                'trust' => __('Not pinned') . ' ' . $summary['trust'],
                'expiring' => __('API user expiring') . ' ' . $summary['expiring'],
            ] as $k => $label)
                <button type="button" @click="f = '{{ $k }}'"
                    :class="f === '{{ $k }}' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-200 border-gray-300 dark:border-gray-600'"
                    class="px-2 py-1 rounded border">{{ $label }}</button>
            @endforeach
        </div>
    </div>
    <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
        {{ $summary['online'] }} / {{ $summary['all'] }} {{ __('online') }}
        @if ($fleetVersion) &middot; {{ $baseline ? __('baseline') : __('fleet release') }} <span class="font-mono">{{ $fleetVersion }}</span> @endif
        &middot; {{ __('backup overdue after 7 days') }}
        @if (count($tiles) && Route::has('firewalls.status-export'))
            &middot; <a href="{{ route('firewalls.status-export') }}" class="underline">{{ __('Export CSV') }}</a>
        @endif
    </p>
    @if (!count($tiles))
        <p class="text-sm text-gray-500 dark:text-gray-400 py-8 text-center">{{ __('No firewalls yet.') }}</p>
    @endif
    <div class="space-y-4 overflow-y-auto" style="max-height: 520px;">
        @foreach ($groups as $company => $items)
            <div>
                @if ($boardGroup)
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-2">{{ $company }}</div>
                @endif
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                    @foreach ($items as $t)
                        <a href="{{ $t['url'] }}"
                            x-show="f === 'all' || {{ json_encode($t['problems']) }}.includes(f)"
                            class="block rounded-lg border p-3 hover:shadow transition
                                {{ $t['severity'] === 3 ? 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-950/30'
                                    : ($t['severity'] === 2 ? 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30'
                                    : 'border-green-200 bg-green-50 dark:border-green-900 dark:bg-green-950/20') }}">
                            <div class="flex items-center justify-between">
                                <span class="font-semibold text-sm text-gray-900 dark:text-gray-100 truncate">{{ $t['name'] }}</span>
                                <span class="text-xs font-medium px-2 py-0.5 rounded-full
                                    {{ $t['online'] === true ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'
                                        : ($t['online'] === false ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
                                        : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200') }}">
                                    {{ $t['online'] === true ? __('Online') : ($t['online'] === false ? __('Offline') : __('Unknown')) }}
                                </span>
                            </div>
                            @if ($t['address'])
                                <div class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ $t['address'] }}</div>
                            @endif
                            <dl class="mt-2 grid grid-cols-2 gap-x-2 gap-y-1 text-xs">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Last check') }}</dt>
                                <dd class="text-gray-800 dark:text-gray-200">{{ $t['seen'] ? $t['seen']->diffForHumans() : '-' }}</dd>
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Release') }}</dt>
                                <dd class="font-mono {{ $t['versionDiffers'] ? 'text-amber-700 dark:text-amber-300 font-semibold' : 'text-gray-800 dark:text-gray-200' }}">{{ $t['version'] !== '' ? $t['version'] : '-' }}</dd>
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Last backup') }}</dt>
                                <dd class="{{ $t['backupOverdue'] ? 'text-amber-700 dark:text-amber-300 font-semibold' : 'text-gray-800 dark:text-gray-200' }}">
                                    {{ $t['bkAt'] ? $t['bkAt']->diffForHumans() : ($t['bkFailed'] ? __('failed') : __('none')) }}
                                </dd>
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('API user') }}</dt>
                                <dd class="{{ $t['expiring'] ? 'text-red-700 dark:text-red-300 font-semibold' : 'text-gray-800 dark:text-gray-200' }}">
                                    {{ $t['expires'] ? __('expires') . ' ' . $t['expires']->format('Y-m-d') : '-' }}{{ $t['tier'] ? ' · ' . $t['tier'] : '' }}
                                </dd>
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Certificate') }}</dt>
                                <dd class="{{ $t['trust'] === 'not pinned' ? 'text-amber-700 dark:text-amber-300 font-semibold' : 'text-gray-800 dark:text-gray-200' }}">{{ __($t['trust']) }}</dd>
                            </dl>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</div>
