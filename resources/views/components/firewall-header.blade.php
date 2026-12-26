@props(['title', 'firewall'])

<div>
    <div class="flex justify-between items-start">
        <div>
            <div class="flex items-center space-x-2.5">
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    {{ $title }}
                </h2>
                <img
                    src="{{ '/images/durg-fw.svg' }}"
                    alt="{{ $firewall->os_display_name ?? 'DURG-FW' }}"
                    title="{{ $firewall->os_display_name ?? 'DURG-FW' }}"
                    class="w-5 h-5 shrink-0 rounded"
                    loading="lazy"
                >
                @if (!empty($firewall->ha_peer_id))
                    @php $haRole = \App\Services\DurgHaPair::role(\App\Services\DurgHaPair::state($firewall)); @endphp
                    <a href="{{ route('status.carp', $firewall) }}"
                        class="px-2 py-0.5 text-xs font-medium rounded-full {{ $haRole === 'MASTER' ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200' : ($haRole === 'BACKUP' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200') }}"
                        title="HA pair with {{ $firewall->haPeer?->name }}">HA {{ $firewall->ha_role }} &middot; {{ $haRole ?? 'state not known' }}</a>
                @endif
                @if (method_exists($firewall, 'isMonitorTier') && $firewall->isMonitorTier())
                    <span class="px-2 py-0.5 text-xs font-medium rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
                        title="Enrolled in the monitor tier: DURG-CMS may read this unit but not change it">Monitor tier &middot; read-only</span>
                @endif
            </div>
            <div class="mt-1 flex flex-col sm:flex-row sm:items-center">
                <div class="text-sm text-gray-500 dark:text-gray-400 flex flex-wrap items-center gap-y-1">
                    <a href="{{ route('dashboard') }}"
                        class="font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300 transition-colors duration-200">
                        Dashboard
                    </a>
                    <span class="mx-1 sm:mx-2 text-gray-400 dark:text-gray-500" aria-hidden="true">&rsaquo;</span>
                    <a href="{{ route('companies.show', $firewall->company) }}"
                        class="font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300 transition-colors duration-200 max-w-[10rem] sm:max-w-none truncate block sm:inline"
                        title="{{ $firewall->company->name ?? 'Unknown Group' }}">
                        {{ $firewall->company->name ?? 'Unknown Group' }}
                    </a>
                    <span class="mx-1 sm:mx-2 text-gray-400 dark:text-gray-500" aria-hidden="true">&rsaquo;</span>
                    <a href="{{ route('firewall.dashboard', $firewall) }}"
                        class="font-medium hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors duration-200 max-w-[8rem] sm:max-w-none block sm:inline-block">
                        <span
                            class="truncate block sm:inline">{{ \Illuminate\Support\Str::replaceFirst(($firewall->company->name ?? '') . ' - ', '', $firewall->name) }}</span>
                    </a>
                </div>
                <!-- URL Link - Separator on mobile/desktop? -->
                <span class="hidden sm:inline mx-2 text-gray-300 dark:text-gray-600">|</span>
                <a href="{{ \Illuminate\Support\Str::startsWith($firewall->url, ['http://', 'https://']) ? $firewall->url : 'https://' . $firewall->url }}"
                    target="_blank" rel="noopener noreferrer"
                    class="mt-1 sm:ml-0 text-xs text-gray-400 hover:text-indigo-500 dark:text-gray-500 dark:hover:text-indigo-400 flex items-center transition-colors duration-200">
                    <span>{{ parse_url(\Illuminate\Support\Str::startsWith($firewall->url, ['http://', 'https://']) ? $firewall->url : 'https://' . $firewall->url, PHP_URL_HOST) }}</span>
                    <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                    </svg>
                </a>
            </div>
        </div>
        @if(isset($actions))
            <div class="ml-4 flex-shrink-0">
                {{ $actions }}
            </div>
        @endif
    </div>
    @php
        // rc12: on the secondary of an HA pair, pages whose settings the primary synchronises
        $haSynced = false;
        if (($firewall->ha_role ?? null) === 'secondary') {
            $haItems = array_filter(array_map('trim', explode(',', (string) ($firewall->ha_sync_items ?: 'aliases,rules,nat,virtualip'))));
            $haPages = ['aliases' => 'firewall.aliases*', 'categories' => 'firewall.categories*', 'rules' => 'firewall.rules*',
                        'nat' => 'firewall.nat*', 'virtualip' => 'firewall.virtual_i*', 'schedules' => 'firewall.schedules*'];
            foreach ($haItems as $it) { if (isset($haPages[$it]) && request()->routeIs($haPages[$it])) { $haSynced = true; } }
        }
    @endphp
    @if($haSynced)
        <div class="mt-3 p-3 rounded-md border border-amber-300 bg-amber-50 text-amber-900 dark:bg-amber-900/30 dark:border-amber-700 dark:text-amber-200 text-sm">
            <strong>Secondary of an HA pair.</strong> {{ ucfirst(\App\Services\DurgHaPair::syncWords($firewall->ha_sync_items)) }} are synchronised from the primary
            @if($firewall->haPeer)<a class="underline" href="{{ str_replace('/firewall/' . $firewall->id . '/', '/firewall/' . $firewall->haPeer->id . '/', url()->current()) }}">{{ $firewall->haPeer->name }}</a>@endif:
            changes made here are overwritten at its next synchronisation. Make them on the primary.
        </div>
    @endif
</div>