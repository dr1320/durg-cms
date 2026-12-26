{{-- DURG-CMS 3.1 home page: posture, fleet at a glance, daily briefing, top risks, sites, last 24 hours --}}
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Home') }}</h2>
    </x-slot>

    @php
        $card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700';
        $muted = 'text-gray-500 dark:text-gray-400';
        $tz = config('app.timezone');
        $score = $posture['score'];
        $scoreColor = $score === null ? '#94A3B8' : ($score >= 80 ? '#16A34A' : ($score >= 60 ? '#EA580C' : '#DC2626'));
        $dot = ['critical' => 'bg-red-600', 'high' => 'bg-orange-500', 'warning' => 'bg-yellow-400', 'info' => 'bg-blue-500', 'ok' => 'bg-green-500', 'offline' => 'bg-red-600', 'pending' => 'bg-gray-400'];
        $stateLabel = ['offline' => 'offline', 'critical' => 'critical alert', 'high' => 'high alert', 'warning' => 'warning', 'ok' => 'all fine', 'pending' => 'not polled yet'];
        $sigOld = count(array_filter($f['units'], fn ($u) => ($u['checks']['sig'] ?? null) === false));
        $circ = 2 * M_PI * 52;
    @endphp

    <div class="py-6" x-data="{ kind: 'all' }">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-6 text-gray-900 dark:text-gray-100">

            {{-- greeting --}}
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold">{{ __($greeting) }}, {{ rtrim(auth()->user()->name, '.') }}.</h1>
                    <p class="text-sm {{ $muted }}">{{ $now->copy()->timezone($tz)->format('l j F Y') }} · {{ $f['total'] }} {{ __('firewalls') }} · {{ count($sites) }} {{ count($sites) === 1 ? __('site') : __('sites') }}</p>
                </div>
                @if ($lastLogin)
                    <p class="text-xs {{ $muted }}" title="{{ __('From the audit trail') }}">
                        {{ __('Previous sign-in') }}: {{ $lastLogin['at']->timezone($tz)->format('d M H:i') }}@if($lastLogin['ip']) {{ __('from') }} {{ $lastLogin['ip'] }}@endif ·
                        <span class="{{ $lastLogin['failed'] ? 'text-red-600 dark:text-red-400 font-semibold' : '' }}">{{ $lastLogin['failed'] }} {{ __('failed attempts since') }}</span>
                    </p>
                @endif
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                {{-- posture --}}
                <section class="{{ $card }} p-5 flex gap-5 items-center" aria-labelledby="home-posture">
                    <svg viewBox="0 0 120 120" class="w-32 h-32 shrink-0" role="img" aria-label="{{ __('Security posture') }} {{ $score ?? '–' }} {{ __('of 100') }}">
                        <circle cx="60" cy="60" r="52" fill="none" stroke="currentColor" class="text-gray-200 dark:text-gray-700" stroke-width="12" />
                        <circle cx="60" cy="60" r="52" fill="none" stroke="{{ $scoreColor }}" stroke-width="12" stroke-linecap="round"
                            stroke-dasharray="{{ round($circ * ($score ?? 0) / 100, 1) }} {{ round($circ, 1) }}" transform="rotate(-90 60 60)" />
                        <text x="60" y="64" text-anchor="middle" font-size="30" font-weight="700" fill="currentColor">{{ $score ?? '–' }}</text>
                        <text x="60" y="84" text-anchor="middle" font-size="11" fill="currentColor" opacity=".6">{{ __('of 100') }}</text>
                    </svg>
                    <div class="min-w-0">
                        <h2 id="home-posture" class="font-semibold">{{ __('Security posture') }}</h2>
                        @if ($postureDelta && $postureDelta['points'] !== 0)
                            <p class="text-sm font-medium {{ $postureDelta['points'] > 0 ? 'text-green-700 dark:text-green-400' : 'text-red-600 dark:text-red-400' }}">
                                {{ $postureDelta['points'] > 0 ? '↑' : '↓' }} {{ abs($postureDelta['points']) }} {{ __('points in') }} {{ $postureDelta['days'] }} {{ __('days') }}</p>
                        @endif
                        @if ($posture['reasons'])
                            <ul class="mt-2 text-sm space-y-0.5">
                                @foreach (array_slice($posture['reasons'], 0, 4) as $r)
                                    <li><span class="font-mono text-red-600 dark:text-red-400">−{{ $r['points'] }}</span> {{ $r['text'] }}</li>
                                @endforeach
                            </ul>
                        @elseif ($score !== null)
                            <p class="mt-2 text-sm text-green-700 dark:text-green-400">{{ __('No deductions: alerts, availability and all six controls are in order.') }}</p>
                        @endif
                        <p class="mt-2 text-xs {{ $muted }}">{{ __('Open alerts, offline units and six controls: firmware, integrity, backup, certificate, IDS/IPS, signatures.') }}</p>
                    </div>
                </section>

                {{-- fleet at a glance --}}
                <section class="{{ $card }} p-5" aria-labelledby="home-glance">
                    <h2 id="home-glance" class="font-semibold mb-3">{{ __('Fleet at a glance') }}</h2>
                    <div class="grid grid-cols-2 gap-3">
                        @foreach ([
                            [$f['online'] . ' / ' . $f['total'], 'firewalls online', route('dashboard') . '#fleet-table', $f['offline'] ? 'text-red-600 dark:text-red-400' : ''],
                            [$f['counts']['critical'], 'critical alerts open', route('dashboard'), $f['counts']['critical'] ? 'text-red-600 dark:text-red-400' : ''],
                            [$f['compliance']['fw'][1] ? $f['compliance']['fw'][0] . ' / ' . $f['compliance']['fw'][1] : '–', $f['baseline'] !== '' ? 'on baseline ' . $f['baseline'] : 'no baseline set', route('dashboard') . '#fleet-compliance', ''],
                            [$sigOld, 'units with old signatures', route('dashboard') . '#fleet-fresh', $sigOld ? 'text-orange-600 dark:text-orange-300' : ''],
                        ] as [$v, $l, $href, $cls])
                            <a href="{{ $href }}" class="block rounded-md border border-gray-200 dark:border-gray-700 p-3 hover:ring-2 hover:ring-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <span class="block text-2xl font-bold {{ $cls }}">{{ $v }}</span>
                                <span class="block text-xs {{ $muted }}">{{ __($l) }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>

                {{-- daily briefing --}}
                <section class="{{ $card }} p-5" aria-labelledby="home-brief">
                    <h2 id="home-brief" class="font-semibold mb-3">{{ __('Briefing') }}</h2>
                    <ul class="space-y-2 text-sm">
                        @foreach ($briefing as $b)
                            <li class="flex gap-2"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $dot[$b['level']] ?? 'bg-gray-400' }}" aria-hidden="true"></span><span>{{ $b['text'] }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-xs {{ $muted }}">{{ __('Written from the fleet data and the audit trail when this page opens.') }}</p>
                </section>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-5 gap-6">
                {{-- sites --}}
                <section class="{{ $card }} p-5 xl:col-span-3" aria-labelledby="home-sites">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <h2 id="home-sites" class="font-semibold">{{ __('Sites') }}</h2>
                        <span class="flex gap-3 text-xs {{ $muted }}">
                            <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-green-500"></span>{{ __('All fine') }}</span>
                            <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-yellow-400"></span>{{ __('Warning') }}</span>
                            <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-orange-500"></span>{{ __('High') }}</span>
                            <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-red-600"></span>{{ __('Critical or offline') }}</span>
                        </span>
                    </div>
                    @forelse ($sites as $s)
                        <div class="py-2 border-t border-gray-100 dark:border-gray-700 first:border-t-0">
                            <div class="flex items-center gap-2 text-sm font-medium"><span class="h-2.5 w-2.5 rounded-full {{ $dot[$s['worst']] }}" aria-hidden="true"></span>{{ $s['name'] }}
                                <span class="text-xs font-normal {{ $muted }}">{{ count($s['units']) }} {{ count($s['units']) === 1 ? __('unit') : __('units') }}</span></div>
                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                @foreach ($s['units'] as $u)
                                    <a href="{{ $u['url'] }}" title="{{ $u['name'] }}: {{ __($stateLabel[$u['state']]) }}"
                                        class="inline-flex items-center gap-1.5 rounded border border-gray-200 dark:border-gray-600 px-2 py-0.5 text-xs hover:bg-gray-50 dark:hover:bg-gray-700">
                                        <span class="h-2 w-2 rounded-full {{ $dot[$u['state']] }}" aria-hidden="true"></span>{{ $u['name'] }}
                                        <span class="sr-only">{{ __($stateLabel[$u['state']]) }}</span>
                                        @if ($u['alerts'])<span class="{{ $muted }}">· {{ $u['alerts'] }}</span>@endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="text-sm {{ $muted }}">{{ __('No firewalls yet.') }} <a href="{{ route('firewalls.index') }}" class="underline">{{ __('Add one') }}</a></p>
                    @endforelse
                </section>

                {{-- top risks --}}
                <section class="{{ $card }} p-5 xl:col-span-2" aria-labelledby="home-risks">
                    <h2 id="home-risks" class="font-semibold mb-3">{{ __('Top risks now') }}</h2>
                    @forelse ($risks as $r)
                        <div class="py-2 border-t border-gray-100 dark:border-gray-700 first:border-t-0">
                            <div class="flex items-start gap-2">
                                <span class="mt-0.5 shrink-0 rounded px-1.5 py-0.5 text-[11px] font-bold uppercase {{ $r['severity'] === 'critical' ? 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200' : 'bg-orange-100 text-orange-800 dark:bg-orange-900/50 dark:text-orange-200' }}">{{ $r['severity'] }}</span>
                                <div class="min-w-0 text-sm">
                                    <a href="{{ $r['unit_alerts_url'] }}" class="font-medium hover:underline">{{ $r['title'] }}</a>
                                    <div class="text-xs {{ $muted }}">{{ $r['unit'] }}@if($r['company']) · {{ $r['company'] }}@endif · {{ $r['last_seen'] }}</div>
                                    @if ($r['advice'])<div class="text-xs mt-0.5">{{ $r['advice'] }}</div>@endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-green-700 dark:text-green-400">{{ __('No critical or high alerts open.') }}</p>
                    @endforelse
                </section>
            </div>

            {{-- last 24 hours --}}
            <section class="{{ $card }} p-5" aria-labelledby="home-tl">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <h2 id="home-tl" class="font-semibold">{{ __('Last 24 hours') }} <span class="text-xs font-normal {{ $muted }}">({{ __('times in') }} {{ $now->copy()->timezone($tz)->format('T') }})</span></h2>
                    <div class="flex gap-1 text-xs" role="group" aria-label="{{ __('Show') }}">
                        @foreach (['all' => 'All', 'alert' => 'Alerts', 'change' => 'Changes', 'login' => 'Sign-ins'] as $k => $l)
                            <button type="button" @click="kind = '{{ $k }}'" :aria-pressed="kind === '{{ $k }}'"
                                :class="kind === '{{ $k }}' ? 'bg-indigo-600 text-white' : 'bg-gray-100 dark:bg-gray-700'" class="rounded px-2.5 py-1">{{ __($l) }}</button>
                        @endforeach
                    </div>
                </div>
                @if ($timeline)
                    <ol class="divide-y divide-gray-100 dark:divide-gray-700 text-sm">
                        @foreach ($timeline as $e)
                            <li class="flex gap-3 py-1.5" x-show="kind === 'all' || kind === '{{ $e['kind'] }}'">
                                <span class="w-20 shrink-0 font-mono text-xs {{ $muted }} pt-0.5">{{ $e['at']->copy()->timezone($tz)->isSameDay($now->copy()->timezone($tz)) ? $e['at']->copy()->timezone($tz)->format('H:i') : __('yest.') . ' ' . $e['at']->copy()->timezone($tz)->format('H:i') }}</span>
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $dot[$e['level']] ?? 'bg-gray-400' }}" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1 break-words">{{ $e['text'] }}</span>
                                @if ($e['unit'])<span class="shrink-0 text-xs {{ $muted }}">{{ $e['unit'] }}</span>@endif
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="text-sm {{ $muted }}">{{ __('Nothing happened in the last 24 hours.') }}</p>
                @endif
                @unless (auth()->user()->isGlobalAdmin())
                    <p class="mt-2 text-xs {{ $muted }}">{{ __('Sign-ins and changes in DURG-CMS are shown to global administrators only.') }}</p>
                @endunless
            </section>
        </div>
    </div>
</x-app-layout>
