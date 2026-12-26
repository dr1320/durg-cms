<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ __('Dashboard') }}
            </h2>
            @if(auth()->user()->role === 'admin')
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" @click.away="open = false"
                        class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded inline-flex items-center transition-colors duration-200">
                        <span>Add New</span>
                        <svg class="fill-current h-4 w-4 ml-2 transform transition-transform duration-200"
                            :class="{'rotate-180': open}" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                            <path
                                d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" />
                        </svg>
                    </button>

                    <div x-show="open"
                        class="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-800 rounded-md shadow-xl z-50 ring-1 ring-black ring-opacity-5 divide-y divide-gray-100 dark:divide-gray-700 focus:outline-none"
                        style="display: none;" x-transition:enter="transition ease-out duration-100"
                        x-transition:enter-start="transform opacity-0 scale-95"
                        x-transition:enter-end="transform opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-75"
                        x-transition:leave-start="transform opacity-100 scale-100"
                        x-transition:leave-end="transform opacity-0 scale-95">

                        <!-- Operational -->
                        <div class="py-1">
                            <a href="{{ route('firewalls.create') }}"
                                class="group flex items-center px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/50 hover:text-indigo-700 dark:hover:text-indigo-300 transition-colors duration-150">
                                <svg class="mr-3 h-5 w-5 text-gray-400 group-hover:text-indigo-500 dark:group-hover:text-indigo-400"
                                    xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
                                </svg>
                                Firewall
                            </a>
                            <a href="{{ route('companies.create') }}"
                                class="group flex items-center px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/50 hover:text-indigo-700 dark:hover:text-indigo-300 transition-colors duration-150">
                                <svg class="mr-3 h-5 w-5 text-gray-400 group-hover:text-indigo-500 dark:group-hover:text-indigo-400"
                                    xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                </svg>
                                Group
                            </a>
                        </div>

                        <!-- System -->
                        <div class="py-1">
                            <a href="{{ route('users.create') }}"
                                class="group flex items-center px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/50 hover:text-indigo-700 dark:hover:text-indigo-300 transition-colors duration-150">
                                <svg class="mr-3 h-5 w-5 text-gray-400 group-hover:text-indigo-500 dark:group-hover:text-indigo-400"
                                    xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                                </svg>
                                User
                            </a>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </x-slot>

    {{-- DURG-CMS 2.7.0: this host's web certificate expires soon (durgctl cert --renew / --import) --}}
    @if (auth()->user()->isGlobalAdmin())
        @php
            $durgPem = @file_get_contents('/etc/durg/tls/cert.pem');
            $durgCrt = $durgPem ? @openssl_x509_parse($durgPem) : null;
            $durgDays = $durgCrt ? (int) floor(($durgCrt['validTo_time_t'] - time()) / 86400) : null;
        @endphp
        @if ($durgDays !== null && $durgDays <= 60)
            <div class="max-w-full mx-auto sm:px-6 lg:px-8 mt-4">
                <div class="p-3 rounded border border-red-300 bg-red-50 text-red-800 dark:bg-red-950/30 dark:border-red-800 dark:text-red-200 text-sm">
                    {{ $durgDays < 0 ? __('The DURG-CMS web certificate has expired.') : __('The DURG-CMS web certificate expires in :d days.', ['d' => $durgDays]) }}
                    {{ __('On the host: sudo durgctl cert --renew (self-signed) or durgctl cert --import (your organisation\'s certificate).') }}
                </div>
            </div>
        @endif
    @endif

    {{-- DURG-CMS 2.9.0: fleet dashboard (alerts, threats, signature freshness, compliance, fleet table).
         Data: DurgFleetDashboard (database + status cache); no call to a unit while the page loads. --}}
    <script>
        window.durgFleet = function () {
            return {
                alerts: @json($alerts),
                units: @json($units),
                sev: 'all',
                showAcked: false,
                unitFilter: 'all',
                search: '',
                selId: null,
                comment: '',
                busy: false,
                error: '',
                canAck: @json($canAcknowledge),
                sevRank: { critical: 0, high: 1, warning: 2 },
                get sel() { return this.alerts.find(a => a.id === this.selId) || null; },
                get shownAlerts() {
                    return this.alerts.filter(a => (this.sev === 'all' || a.severity === this.sev) && (this.showAcked || !a.acknowledged));
                },
                count(sev) { return this.alerts.filter(a => a.severity === sev && !a.acknowledged).length; },
                get ackedCount() { return this.alerts.filter(a => a.acknowledged).length; },
                get shownUnits() {
                    const q = this.search.trim().toLowerCase();
                    return this.units.filter(u => (this.unitFilter === 'all' || u.state === this.unitFilter
                            || (this.unitFilter === 'alerts' && u.alerts > 0))
                        && (q === '' || (u.name + ' ' + (u.company || '') + ' ' + (u.version || '')).toLowerCase().includes(q)));
                },
                pickSev(s) { this.sev = (this.sev === s && s !== 'all') ? 'all' : s; },
                blockIp: '',
                blockHours: 24,
                blockMsg: '',
                open(a) { this.selId = a.id; this.comment = ''; this.error = ''; this.blockMsg = ''; this.blockIp = (a.block_ips || [])[0] || ''; },
                csrf() { return document.querySelector('meta[name="csrf-token"]').content; },
                async block(a) {
                    if (!this.canAck || this.busy || !this.blockIp) return;
                    if (!confirm(`Block ${this.blockIp} on ${a.unit} for ${this.blockHours} h? Traffic from it is dropped at once.`)) return;
                    this.busy = true; this.error = ''; this.blockMsg = '';
                    try {
                        const r = await fetch(a.block_url, { method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() },
                            body: JSON.stringify({ ip: this.blockIp, hours: Number(this.blockHours), comment: this.comment || null }) });
                        const j = await r.json().catch(() => ({}));
                        if (!r.ok || !j.ok) { this.error = j.message || ('Not blocked (HTTP ' + r.status + ')'); return; }
                        a.blocks = (a.blocks || []).filter(b => b.ip !== j.block.ip).concat([j.block]);
                        this.blockMsg = `${j.block.ip} is blocked on ${a.unit} until ${j.block.expires_at}.`;
                    } catch (e) { this.error = 'Not blocked: ' + e.message; } finally { this.busy = false; }
                },
                async unblock(a, b) {
                    if (!this.canAck || this.busy) return;
                    if (!confirm(`Remove the block of ${b.ip} on ${a.unit} now?`)) return;
                    this.busy = true; this.error = ''; this.blockMsg = '';
                    try {
                        const r = await fetch(b.remove_url, { method: 'DELETE',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() } });
                        const j = await r.json().catch(() => ({}));
                        if (!r.ok || !j.ok) { this.error = j.message || ('Not removed (HTTP ' + r.status + ')'); return; }
                        a.blocks = (a.blocks || []).filter(x => x.id !== b.id);
                        this.blockMsg = `The block of ${b.ip} is removed.`;
                    } catch (e) { this.error = 'Not removed: ' + e.message; } finally { this.busy = false; }
                },
                badge(s) {
                    return s === 'critical' ? 'bg-red-600 text-white' : (s === 'high' ? 'bg-orange-400 text-gray-900' : 'bg-yellow-300 text-gray-900');
                },
                async ack(a, undo) {
                    if (!this.canAck || this.busy) return;
                    this.busy = true; this.error = '';
                    try {
                        const r = await fetch(a.ack_url, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                            body: JSON.stringify({ comment: undo ? null : this.comment, undo: !!undo })
                        });
                        const j = await r.json().catch(() => ({}));
                        if (!r.ok || !j.ok) { this.error = j.message || ('Not saved (HTTP ' + r.status + ')'); return; }
                        Object.assign(a, { acknowledged: j.acknowledged, ack_by: j.ack_by, ack_at: j.ack_at, ack_comment: j.ack_comment });
                        this.comment = '';
                    } catch (e) {
                        this.error = 'Not saved: ' + e.message;
                    } finally {
                        this.busy = false;
                    }
                },
            };
        };
    </script>

    @php
        $card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700';
        $muted = 'text-gray-500 dark:text-gray-400';
        $maxHour = max(1, max($hours));
        $fmt = fn ($n) => number_format((int) $n);
        $pct = fn ($p) => $p[1] > 0 ? round($p[0] * 100 / $p[1]) : null;
        $ageClass = fn ($d) => $d === null ? 'bg-gray-300 dark:bg-gray-600' : ($d > 30 ? 'bg-red-500' : ($d > 7 ? 'bg-orange-400' : 'bg-green-500'));
        $ageText = fn ($d) => $d === null ? $muted : ($d > 30 ? 'text-red-600 dark:text-red-400 font-semibold' : ($d > 7 ? 'text-orange-600 dark:text-orange-300 font-semibold' : $muted));
        $compRows = [
            ['Firmware on baseline' . ($baseline !== '' ? ' ' . $baseline : ''), $compliance['fw'], $baseline === '' ? 'No baseline set (durgctl baseline <release>)' : 'Units whose version differs are listed under Needs attention'],
            ['File integrity clean', $compliance['integrity'], 'Nightly check of the protected system files on each unit'],
            ['Configuration backup current', $compliance['backup'], 'Last backup successful and less than 35 days old'],
            ['Web GUI certificate valid > 30 days', $compliance['cert'], ''],
            ['IDS/IPS running', $compliance['ids'], 'Units where Intrusion Detection is enabled and running'],
            ['Signatures current (≤ 7 days)', $compliance['sig'], 'IDS rules and antivirus signatures'],
        ];
    @endphp

    <div class="py-6" x-data="durgFleet()">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-6 text-gray-900 dark:text-gray-100">

            {{-- title, scope --}}
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold">{{ __('Fleet overview') }}</h1>
                    <p class="text-sm {{ $muted }}">{{ __('Status every minute, security summary every 5 minutes, from each unit.') }}
                        {{ $online }} {{ __('of') }} {{ $total }} {{ __('units online') }}@if($pending) , {{ $pending }} {{ __('not polled yet') }}@endif.</p>
                </div>
                @if (count($companies) > 1)
                    <form method="GET" action="{{ route('dashboard') }}" class="flex items-center gap-2">
                        <label for="fleet-company" class="text-sm {{ $muted }}">{{ __('Group') }}</label>
                        <select id="fleet-company" name="company" onchange="this.form.submit()"
                            class="text-sm rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                            <option value="">{{ __('All groups') }}</option>
                            @foreach ($companies as $cid => $cname)
                                <option value="{{ $cid }}" @selected($companyId === (int) $cid)>{{ $cname }}</option>
                            @endforeach
                        </select>
                        <noscript><button class="text-sm underline">{{ __('Show') }}</button></noscript>
                    </form>
                @endif
            </div>

            @if ($needsSummary > 0 && $total > 0)
                <div class="p-3 rounded-md border border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-950/40 text-sm text-blue-900 dark:text-blue-100">
                    {{ $needsSummary }} {{ $needsSummary === 1 ? __('unit does') : __('units do') }} {{ __('not send the security summary yet. DURG-FW 4.0.21 and later send it (IDS/IPS, antivirus, integrity, logins, certificate); on older units only the IDS alerts are read, through the IDS API (manage tier).') }}
                </div>
            @endif

            {{-- tiles --}}
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
                <button type="button" @click="unitFilter = 'all'; sev = 'all'" class="{{ $card }} text-left p-4 hover:ring-2 hover:ring-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <span class="flex items-center gap-2 text-xs font-medium {{ $muted }}"><span class="h-2 w-2 rounded-full bg-indigo-500"></span>{{ __('Units') }}</span>
                    <span class="block text-3xl font-bold mt-1">{{ $total }}</span>
                    <span class="block text-xs {{ $muted }} mt-1">{{ $online }} {{ __('online') }} · {{ $offline }} {{ __('offline') }}</span>
                </button>
                <button type="button" @click="unitFilter = unitFilter === 'offline' ? 'all' : 'offline'; $nextTick(() => document.getElementById('fleet-table').scrollIntoView({behavior: 'smooth'}))"
                    :class="unitFilter === 'offline' ? 'ring-2 ring-indigo-500' : ''" class="{{ $card }} text-left p-4 hover:ring-2 hover:ring-indigo-400 focus:outline-none">
                    <span class="flex items-center gap-2 text-xs font-medium {{ $muted }}"><span class="h-2 w-2 rounded-full {{ $offline ? 'bg-red-600' : 'bg-green-500' }}"></span>{{ __('Offline') }}</span>
                    <span class="block text-3xl font-bold mt-1">{{ $offline }}</span>
                    <span class="block text-xs {{ $muted }} mt-1">{{ $offline ? __('see the firewall table') : __('all units answer') }}</span>
                </button>
                @foreach (['critical' => ['Critical', 'bg-red-600'], 'high' => ['High', 'bg-orange-400'], 'warning' => ['Warning', 'bg-yellow-300']] as $sk => [$sl, $sc])
                    <button type="button" @click="pickSev('{{ $sk }}')" :class="sev === '{{ $sk }}' ? 'ring-2 ring-indigo-500' : ''"
                        class="{{ $card }} text-left p-4 hover:ring-2 hover:ring-indigo-400 focus:outline-none">
                        <span class="flex items-center gap-2 text-xs font-medium {{ $muted }}"><span class="h-2 w-2 rounded-full {{ $sc }}"></span>{{ __($sl) }}</span>
                        <span class="block text-3xl font-bold mt-1" x-text="count('{{ $sk }}')">{{ $counts[$sk] }}</span>
                        <span class="block text-xs {{ $muted }} mt-1">{{ __('open, not acknowledged') }}</span>
                    </button>
                @endforeach
                <a href="#fleet-compliance" class="{{ $card }} block p-4 hover:ring-2 hover:ring-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <span class="flex items-center gap-2 text-xs font-medium {{ $muted }}"><span class="h-2 w-2 rounded-full bg-green-500"></span>{{ __('On baseline') }}</span>
                    <span class="block text-3xl font-bold mt-1">{{ $compliance['fw'][1] ? $compliance['fw'][0] . ' / ' . $compliance['fw'][1] : '–' }}</span>
                    <span class="block text-xs {{ $muted }} mt-1">{{ $baseline !== '' ? __('firmware') . ' ' . $baseline : __('no baseline set') }}</span>
                </a>
            </div>

            <div class="flex flex-wrap gap-6 items-start">
                {{-- needs attention --}}
                <section class="{{ $card }} flex-[999_1_640px] min-w-0" aria-labelledby="fleet-attention">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <div>
                            <h2 id="fleet-attention" class="font-semibold">{{ __('Needs attention') }}</h2>
                            <p class="text-xs {{ $muted }}"><span x-text="shownAlerts.length"></span> {{ __('shown') }} · <span x-text="ackedCount"></span> {{ __('acknowledged') }} · {{ __('by severity, then most recent') }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Severity') }}">
                            @foreach (['all' => 'All', 'critical' => 'Critical', 'high' => 'High', 'warning' => 'Warning'] as $sk => $sl)
                                <button type="button" @click="sev = '{{ $sk }}'" :aria-pressed="sev === '{{ $sk }}'"
                                    :class="sev === '{{ $sk }}' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-gray-900 border-gray-300 dark:border-gray-600'"
                                    class="text-xs font-medium px-3 py-1.5 rounded-md border">{{ __($sl) }}</button>
                            @endforeach
                            <label class="flex items-center gap-1.5 text-xs {{ $muted }} ml-1">
                                <input type="checkbox" x-model="showAcked" class="rounded border-gray-300 dark:border-gray-600 dark:bg-gray-900">{{ __('acknowledged too') }}
                            </label>
                        </div>
                    </div>
                    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                        <template x-for="a in shownAlerts" :key="a.id">
                            <li class="flex flex-wrap sm:flex-nowrap items-start gap-3 px-4 py-3" :class="a.acknowledged ? 'opacity-60' : ''">
                                <span class="shrink-0 w-20 text-center text-[11px] font-bold uppercase tracking-wide rounded px-1 py-0.5" :class="badge(a.severity)" x-text="a.severity"></span>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-semibold">
                                        <span x-text="a.title"></span>
                                        <span x-show="a.acknowledged" class="ml-1 text-[11px] font-medium px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200">{{ __('acknowledged') }}</span>
                                    </p>
                                    <p class="text-xs {{ $muted }} mt-0.5 truncate">
                                        <span class="font-mono text-gray-700 dark:text-gray-300" x-text="a.unit"></span>
                                        <template x-if="a.company"><span> · <span x-text="a.company"></span></span></template>
                                        <template x-if="a.detail"><span> · <span x-text="a.detail"></span></span></template>
                                    </p>
                                </div>
                                <span class="shrink-0 text-xs {{ $muted }} text-right w-24" x-text="a.last_seen"></span>
                                <div class="shrink-0 flex gap-2">
                                    <template x-if="canAck && !a.acknowledged">
                                        <button type="button" @click="ack(a, false)" :disabled="busy" class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700">{{ __('Acknowledge') }}</button>
                                    </template>
                                    <template x-if="canAck && a.can_block && (a.block_ips || []).length && !(a.blocks || []).length">
                                        <button type="button" @click="open(a)" class="text-xs font-medium px-3 py-1.5 rounded-md border border-red-300 text-red-700 dark:border-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-900/30">{{ __('Block IP') }}</button>
                                    </template>
                                    <template x-if="(a.blocks || []).length">
                                        <span class="text-[11px] font-medium px-1.5 py-1 rounded bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200">{{ __('blocked') }}</span>
                                    </template>
                                    <button type="button" @click="open(a)" class="text-xs font-medium px-3 py-1.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white">{{ __('Details') }}</button>
                                </div>
                            </li>
                        </template>
                    </ul>
                    <p x-show="shownAlerts.length === 0" class="px-4 py-8 text-center text-sm {{ $muted }}">
                        <span x-show="alerts.length === 0">{{ __('Nothing needs attention.') }}</span>
                        <span x-show="alerts.length > 0">{{ __('Nothing matches this filter.') }}</span>
                    </p>
                </section>

                {{-- threats --}}
                <section class="{{ $card }} flex-[1_1_360px] min-w-0" aria-labelledby="fleet-threats">
                    <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <h2 id="fleet-threats" class="font-semibold">{{ __('Threats · last 24 h') }}</h2>
                        <p class="text-xs {{ $muted }}">{{ $threat['reporting'] }} {{ __('of') }} {{ $total }} {{ __('units report IDS/antivirus data') }}</p>
                    </div>
                    <dl class="grid grid-cols-2 gap-px bg-gray-200 dark:bg-gray-700">
                        @foreach ([['IDS alerts', $threat['ids_total'], $threat['ids_units'] . ' ' . ($threat['ids_units'] === 1 ? __('unit with alerts') : __('units with alerts'))], ['Dropped by IPS', $threat['ids_blocked'], $threat['ids_total'] ? round($threat['ids_blocked'] * 100 / $threat['ids_total']) . '% ' . __('of alerts') : __('no alerts')], ['Antivirus detections', $threat['av'], __('Antivirus: proxy (Web Content Scanning) and scans')], ['Failed logins', $threat['logins'], __('web GUI, SSH, console')], ['Applications detected', $threat['apps_total'], $threat['apps_blocked'] . ' ' . __('blocked (Layer 7)')], ['AI findings waiting', $threat['ai_pending'], $threat['ai_units'] . ' ' . ($threat['ai_units'] === 1 ? __('unit with AI on') : __('units with AI on'))]] as [$tl, $tv, $tn])
                            <div class="bg-white dark:bg-gray-800 px-4 py-3">
                                <dt class="text-xs {{ $muted }}">{{ __($tl) }}</dt>
                                <dd class="text-2xl font-bold">{{ $fmt($tv) }}</dd>
                                <dd class="text-[11px] {{ $muted }}">{{ $tn }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="px-4 pt-3">
                        <p class="text-xs {{ $muted }} mb-2">{{ __('IDS alerts per hour') }}</p>
                        <div class="flex items-end gap-0.5 h-20 border-b border-gray-300 dark:border-gray-600" role="img"
                            aria-label="{{ __('IDS alerts per hour over the last 24 hours, highest') }} {{ max($hours) }}">
                            @foreach ($hours as $hv)
                                <div class="flex-1 rounded-t-sm {{ $hv > 0 && $hv >= $maxHour * 0.5 ? 'bg-orange-400' : 'bg-indigo-400 dark:bg-indigo-500' }}"
                                    style="height: {{ $hv > 0 ? max(3, round($hv / $maxHour * 78)) : 2 }}px" title="{{ $hv }}"></div>
                            @endforeach
                        </div>
                        <div class="flex justify-between text-[11px] {{ $muted }} mt-1"><span>-24 h</span><span>-18 h</span><span>-12 h</span><span>-6 h</span><span>{{ __('now') }}</span></div>
                    </div>
                    @foreach ([['Top IDS signatures', $sigs, false], ['Top IDS sources', $sources, true], ['Top applications (Layer 7)', $apps, false], ['Antivirus detections', $av, false], ['Failed-login sources', $loginSources, true]] as [$ll, $rows, $mono])
                        <div class="px-4 pt-3 pb-1">
                            <h3 class="text-sm font-semibold mb-1">{{ __($ll) }}</h3>
                            @forelse ($rows as $r)
                                <div class="flex justify-between gap-3 text-xs py-1 border-b border-gray-100 dark:border-gray-700" title="{{ $r['unit_names'] }}">
                                    <span class="truncate {{ $mono ? 'font-mono' : '' }}">{{ $r['name'] }}</span>
                                    <span class="{{ $muted }} whitespace-nowrap">{{ $fmt($r['count']) }} · {{ $r['units'] }} {{ $r['units'] === 1 ? __('unit') : __('units') }}</span>
                                </div>
                            @empty
                                <p class="text-xs {{ $muted }} py-1">{{ __('none') }}</p>
                            @endforelse
                        </div>
                    @endforeach
                    <div class="h-3"></div>
                </section>
            </div>

            <div class="flex flex-wrap gap-6 items-start">
                {{-- signature freshness --}}
                <section class="{{ $card }} flex-[3_1_560px] min-w-0" aria-labelledby="fleet-fresh">
                    <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <h2 id="fleet-fresh" class="font-semibold">{{ __('Signature freshness') }}</h2>
                        <p class="text-xs {{ $muted }}">{{ __('Age of the IDS rules and the antivirus engine databases. Air-gapped units only get new signatures from an imported pack. Green ≤ 7 days, orange 8–30, red > 30.') }}</p>
                    </div>
                    <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))]">
                        @forelse ($units as $u)
                            <div class="px-4 py-2.5 border-b border-gray-100 dark:border-gray-700">
                                <div class="flex justify-between text-xs mb-1"><span class="font-mono">{{ $u['name'] }}</span><span class="{{ $muted }}">{{ $u['company'] }}</span></div>
                                @foreach (['IDS' => $u['ids_age'], 'Antivirus' => $u['av_age']] as $lab => $age)
                                    <div class="flex items-center gap-2 text-[11px] {{ $muted }}">
                                        <span class="w-11">{{ $lab }}</span>
                                        <span class="flex-1 h-1.5 rounded bg-gray-200 dark:bg-gray-700"><span class="block h-1.5 rounded {{ $ageClass($age) }}" style="width: {{ $age === null ? 0 : min(100, round($age / 45 * 100) + 4) }}%"></span></span>
                                        <span class="w-16 text-right {{ $ageText($age) }}">{{ $age === null ? __('unknown') : $age . ' d' }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @empty
                            <p class="px-4 py-6 text-sm {{ $muted }}">{{ __('No units.') }}</p>
                        @endforelse
                    </div>
                </section>

                {{-- compliance --}}
                <section id="fleet-compliance" class="{{ $card }} flex-[2_1_340px] min-w-0" aria-labelledby="fleet-comp">
                    <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <h2 id="fleet-comp" class="font-semibold">{{ __('Compliance') }}</h2>
                        <p class="text-xs {{ $muted }}">{{ __('Units that meet each requirement, of the units that report it') }}</p>
                    </div>
                    <div class="px-4 py-3 space-y-3">
                        @foreach ($compRows as [$cl, $cv, $cn])
                            @php $p = $pct($cv); @endphp
                            <div>
                                <div class="flex justify-between text-sm"><span>{{ $cl }}</span><span class="font-semibold">{{ $cv[1] ? $cv[0] . ' / ' . $cv[1] : '–' }}</span></div>
                                <div class="h-2 mt-1 rounded bg-gray-200 dark:bg-gray-700"><div class="h-2 rounded {{ $p === null ? '' : ($p >= 100 ? 'bg-green-500' : ($p >= 80 ? 'bg-orange-400' : 'bg-red-500')) }}" style="width: {{ $p ?? 0 }}%"></div></div>
                                @if ($cn)<p class="text-[11px] {{ $muted }} mt-1">{{ $cn }}</p>@endif
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            {{-- fleet table --}}
            {{-- 3.1: trend, several sites, response, AI --}}
            @php
                $tSeries = ['ids' => ['IDS alerts', '#2563EB'], 'blocked' => ['Blocked by IPS', '#16A34A'], 'av' => ['Malware', '#DC2626'], 'logins' => ['Failed logins', '#EA580C']];
                $tMax = max(1, collect($trend)->max(fn ($d) => max($d['ids'], $d['blocked'], $d['av'], $d['logins'])));
                $tHas = collect($trend)->contains('has', true);
            @endphp
            <div class="flex flex-wrap gap-6 items-start">
                <section class="{{ $card }} flex-[3_1_560px] min-w-0 p-4" aria-labelledby="fleet-trend">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <h2 id="fleet-trend" class="font-semibold">{{ __('Threats · last 7 days') }}</h2>
                        <span class="flex flex-wrap gap-3 text-xs {{ $muted }}">
                            @foreach ($tSeries as [$tl, $tc])<span class="flex items-center gap-1"><span class="h-2 w-3 rounded-sm" style="background: {{ $tc }}"></span>{{ __($tl) }}</span>@endforeach
                        </span>
                    </div>
                    @if ($tHas)
                        <div class="grid grid-cols-7 gap-2 items-end h-40" role="img" aria-label="{{ __('Threats per day, last 7 days') }}">
                            @foreach ($trend as $d)
                                <div class="flex flex-col items-center h-full justify-end" title="{{ $d['day'] }}: {{ $d['ids'] }} IDS, {{ $d['blocked'] }} blocked, {{ $d['av'] }} malware, {{ $d['logins'] }} failed logins">
                                    <div class="flex items-end gap-0.5 h-full w-full justify-center">
                                        @foreach ($tSeries as $tk => [$tl, $tc])
                                            <span class="w-1/5 rounded-t-sm" style="background: {{ $tc }}; height: {{ $d[$tk] ? max(2, round(100 * $d[$tk] / $tMax)) : 0 }}%"></span>
                                        @endforeach
                                    </div>
                                    <span class="text-[11px] {{ $muted }} mt-1">{{ __($d['label']) }}</span>
                                </div>
                            @endforeach
                        </div>
                        <table class="sr-only"><caption>{{ __('Threats per day') }}</caption><tr><th>{{ __('Day') }}</th>@foreach ($tSeries as [$tl, $tc])<th>{{ __($tl) }}</th>@endforeach</tr>
                            @foreach ($trend as $d)<tr><td>{{ $d['day'] }}</td>@foreach ($tSeries as $tk => $x)<td>{{ $d[$tk] }}</td>@endforeach</tr>@endforeach</table>
                    @else
                        <p class="text-sm {{ $muted }}">{{ __('The daily figures build up from the 5-minute security summaries; the first day appears tomorrow.') }}</p>
                    @endif
                </section>

                <section class="{{ $card }} flex-[2_1_360px] min-w-0 p-4" aria-labelledby="fleet-multi">
                    <h2 id="fleet-multi" class="font-semibold">{{ __('Seen at several units') }}</h2>
                    <p class="text-xs {{ $muted }} mb-2">{{ __('The same source address in IDS alerts or failed logins on more than one unit, last 24 h.') }}</p>
                    @forelse ($multiSite as $m)
                        <div class="flex items-center gap-3 py-1.5 border-t border-gray-100 dark:border-gray-700 first:border-t-0 text-sm">
                            <span class="font-mono">{{ $m['ip'] }}</span>
                            <span class="whitespace-nowrap rounded bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200 px-1.5 text-xs font-semibold">{{ $m['sites'] }} {{ __('units') }}</span>
                            <span class="text-xs {{ $muted }} truncate" title="{{ $m['unit_names'] }}">{{ $m['what'] }} · {{ $m['unit_names'] }}</span>
                        </div>
                    @empty
                        <p class="text-sm {{ $muted }}">{{ __('No source address appears at more than one unit.') }}</p>
                    @endforelse
                </section>

                <div class="flex-[1_1_240px] min-w-0 flex flex-col gap-6">
                <section class="{{ $card }} min-w-0 p-4" aria-labelledby="fleet-resp">
                    <h2 id="fleet-resp" class="font-semibold mb-2">{{ __('Response') }}</h2>
                    <div class="text-3xl font-bold">{{ $response['ack_minutes'] === null ? '–' : \App\Services\DurgAlertRules::duration($response['ack_minutes']) }}</div>
                    <div class="text-xs {{ $muted }}">{{ __('average time to acknowledge') }} ({{ $response['acked_30d'] }} {{ $response['acked_30d'] === 1 ? __('alert') : __('alerts') }}, {{ __('30 days') }})</div>
                    <div class="mt-3 text-sm"><span class="font-semibold">{{ $response['open'] }}</span> {{ __('open, not acknowledged') }}</div>
                    <div class="text-xs {{ $muted }}">&lt; 1 h: {{ $response['age']['hour'] }} · &lt; 1 {{ __('day') }}: {{ $response['age']['day'] }} · {{ __('older') }}: <span class="{{ $response['age']['older'] ? 'text-red-600 dark:text-red-400 font-semibold' : '' }}">{{ $response['age']['older'] }}</span></div>
                </section>

                <section class="{{ $card }} min-w-0 p-4" aria-labelledby="fleet-ai">
                    <h2 id="fleet-ai" class="font-semibold mb-2">{{ __('AI assistants') }}</h2>
                    <div class="text-3xl font-bold">{{ $aiFleet['units'] }} / {{ $total }}</div>
                    <div class="text-xs {{ $muted }}">{{ __('units with the AI assistant on') }}</div>
                    <div class="mt-3 text-sm"><span class="font-semibold">{{ $aiFleet['pending'] }}</span> {{ __('suggestions waiting for review') }}</div>
                    @if ($aiFleet['accuracy'])
                        <div class="text-sm">{{ __('Rule-draft accuracy') }}: <span class="font-semibold">{{ $aiFleet['accuracy'][0] === $aiFleet['accuracy'][1] ? $aiFleet['accuracy'][0] : $aiFleet['accuracy'][0] . '–' . $aiFleet['accuracy'][1] }} %</span></div>
                    @endif
                    @if ($aiFleet['models'])
                        <div class="text-xs {{ $muted }} mt-1">@foreach ($aiFleet['models'] as $mn => $mc){{ $mn }} ({{ $mc }})@if (!$loop->last), @endif @endforeach</div>
                    @endif
                </section>
                </div>
            </div>

            {{-- 3.1: compliance by unit --}}
            @php
                $mCols = ['fw' => 'Firmware', 'integrity' => 'Integrity', 'backup' => 'Backup', 'cert' => 'Certificate', 'ids' => 'IDS/IPS', 'sig' => 'Signatures'];
                $mCell = fn ($v) => $v === null ? ['bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300', 'no data', '–'] : ($v ? ['bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-200', 'met', '✓'] : ['bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200', 'not met', '✗']);
            @endphp
            @if ($units)
                <section class="{{ $card }} min-w-0 p-4" aria-labelledby="fleet-matrix">
                    <h2 id="fleet-matrix" class="font-semibold">{{ __('Compliance by unit') }}</h2>
                    <p class="text-xs {{ $muted }} mb-2">{{ __('Each cell is one control on one unit: ✓ met, ✗ not met, – no data. Units with gaps first.') }}</p>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead><tr class="text-left text-xs {{ $muted }}"><th scope="col" class="py-1 pr-3">{{ __('Unit') }}</th>@foreach ($mCols as $ml)<th scope="col" class="py-1 px-1 text-center">{{ __($ml) }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach (collect($units)->sortBy([fn ($a, $b) => collect($b['checks'])->filter(fn ($v) => $v === false)->count() <=> collect($a['checks'])->filter(fn ($v) => $v === false)->count(), fn ($a, $b) => $a['name'] <=> $b['name']])->take(50) as $u)
                                    <tr class="border-t border-gray-100 dark:border-gray-700">
                                        <th scope="row" class="py-1 pr-3 text-left font-medium"><a href="{{ $u['url'] }}" class="hover:underline">{{ $u['name'] }}</a></th>
                                        @foreach ($mCols as $mk => $ml)
                                            @php [$mc, $mt, $ms] = $mCell($u['checks'][$mk] ?? null); @endphp
                                            <td class="px-1 py-1 text-center"><span class="inline-block w-full min-w-[2.5rem] rounded px-1 py-0.5 text-xs font-semibold {{ $mc }}" title="{{ $u['name'] }} · {{ __($ml) }}: {{ __($mt) }}">{{ $ms }}<span class="sr-only"> {{ __($mt) }}</span></span></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            <section id="fleet-table" class="{{ $card }} min-w-0" aria-labelledby="fleet-units">
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                    <div>
                        <h2 id="fleet-units" class="font-semibold">{{ __('Firewalls') }}</h2>
                        <p class="text-xs {{ $muted }}"><span x-text="shownUnits.length"></span> {{ __('of') }} {{ $total }} {{ __('units') }} · <a href="{{ route('firewalls.index') }}" class="underline">{{ __('Firewalls page') }}</a></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="search" x-model="search" aria-label="{{ __('Filter units') }}" placeholder="{{ __('Filter by name, group, version') }}"
                            class="text-sm rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100 w-56 max-w-full">
                        <div class="flex gap-1" role="group" aria-label="{{ __('Unit state') }}">
                            @foreach (['all' => 'All', 'online' => 'Online', 'offline' => 'Offline', 'alerts' => 'With alerts'] as $fk => $fl)
                                <button type="button" @click="unitFilter = '{{ $fk }}'" :aria-pressed="unitFilter === '{{ $fk }}'"
                                    :class="unitFilter === '{{ $fk }}' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-gray-900 border-gray-300 dark:border-gray-600'"
                                    class="text-xs font-medium px-3 py-1.5 rounded-md border">{{ __($fl) }}</button>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-[1100px] w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] uppercase tracking-wide {{ $muted }} border-b border-gray-200 dark:border-gray-700">
                                @foreach (['Unit', 'Group', 'State', 'Firmware', 'Uptime', 'CPU / RAM', 'Gateways', 'IDS', 'Antivirus', 'AI', 'Last backup', 'Alerts'] as $h)
                                    <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">{{ __($h) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <template x-for="u in shownUnits" :key="u.id">
                                <tr class="whitespace-nowrap">
                                    <td class="px-3 py-2"><a :href="u.url" class="font-mono text-indigo-600 dark:text-indigo-400 hover:underline" x-text="u.name"></a></td>
                                    <td class="px-3 py-2" x-text="u.company || '–'"></td>
                                    <td class="px-3 py-2"><span class="inline-flex items-center gap-1.5">
                                        <span class="h-2 w-2 rounded-full" :class="u.state === 'online' ? 'bg-green-500' : (u.state === 'offline' ? 'bg-red-600' : 'bg-gray-400')"></span>
                                        <span x-text="u.state === 'offline' && u.offline_for ? 'offline ' + u.offline_for : u.state"></span></span></td>
                                    <td class="px-3 py-2" :class="u.version_ok === false ? 'text-orange-600 dark:text-orange-300 font-semibold' : ''" x-text="u.version || '–'"></td>
                                    <td class="px-3 py-2" x-text="u.uptime || '–'"></td>
                                    <td class="px-3 py-2" x-text="u.cpu === null ? '–' : u.cpu + '% / ' + u.mem + '%'"></td>
                                    <td class="px-3 py-2" :class="u.gateways_ok === false ? 'text-orange-600 dark:text-orange-300 font-semibold' : ''" x-text="u.gateways || '–'"></td>
                                    <td class="px-3 py-2" :class="u.ids === 'stopped' ? 'text-red-600 dark:text-red-400 font-semibold' : ''" x-text="u.ids || '–'"></td>
                                    <td class="px-3 py-2" :class="u.av === 'stopped' ? 'text-red-600 dark:text-red-400 font-semibold' : ''" x-text="u.av || '–'"></td>
                                    <td class="px-3 py-2" x-text="u.ai || '–'"></td>
                                    <td class="px-3 py-2" :class="u.backup_ok ? '' : 'text-orange-600 dark:text-orange-300'" x-text="u.backup"></td>
                                    <td class="px-3 py-2"><a :href="u.alerts_url" class="text-[11px] font-bold px-2 py-0.5 rounded" :class="u.worst ? badge(u.worst) : 'bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200'" x-text="u.alerts" :aria-label="'Alerts of ' + u.name"></a></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p x-show="shownUnits.length === 0" class="px-4 py-6 text-center text-sm {{ $muted }}">{{ __('No unit matches.') }}</p>
                </div>
            </section>
        </div>

        {{-- alert details --}}
        <div x-show="sel" x-cloak class="fixed inset-0 z-40" @keydown.escape.window="selId = null">
            <div class="absolute inset-0 bg-gray-900/60" @click="selId = null" aria-hidden="true"></div>
            <aside class="absolute right-0 top-0 h-full w-full max-w-lg overflow-y-auto bg-white dark:bg-gray-800 border-l border-gray-200 dark:border-gray-700 p-6 space-y-4 text-gray-900 dark:text-gray-100"
                role="dialog" aria-modal="true" aria-labelledby="alert-title">
                <template x-if="sel">
                    <div class="space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <span class="text-[11px] font-bold uppercase tracking-wide rounded px-2 py-0.5" :class="badge(sel.severity)" x-text="sel.severity"></span>
                                <h2 id="alert-title" class="text-lg font-semibold mt-2" x-text="sel.title"></h2>
                                <p class="text-sm {{ $muted }}"><a :href="sel.unit_url" class="font-mono underline" x-text="sel.unit"></a><span x-show="sel.company"> · <span x-text="sel.company"></span></span></p>
                            </div>
                            <button type="button" @click="selId = null" class="text-sm px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600" aria-label="{{ __('Close details') }}">{{ __('Close') }}</button>
                        </div>
                        <dl class="grid grid-cols-2 gap-3 text-sm">
                            <div class="rounded-md border border-gray-200 dark:border-gray-700 p-2"><dt class="text-xs {{ $muted }}">{{ __('First seen') }}</dt><dd x-text="sel.first_seen"></dd></div>
                            <div class="rounded-md border border-gray-200 dark:border-gray-700 p-2"><dt class="text-xs {{ $muted }}">{{ __('Last seen') }}</dt><dd x-text="sel.last_seen"></dd></div>
                            <div class="rounded-md border border-gray-200 dark:border-gray-700 p-2"><dt class="text-xs {{ $muted }}">{{ __('Count') }}</dt><dd x-text="sel.count"></dd></div>
                            <div class="rounded-md border border-gray-200 dark:border-gray-700 p-2"><dt class="text-xs {{ $muted }}">{{ __('Category') }}</dt><dd x-text="sel.category"></dd></div>
                        </dl>
                        <p class="text-sm" x-show="sel.detail" x-text="sel.detail"></p>
                        <div x-show="sel.evidence.length">
                            <h3 class="text-sm font-semibold mb-1">{{ __('Evidence') }}</h3>
                            <ul class="rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 p-3 font-mono text-xs space-y-1 break-all">
                                <template x-for="(e, i) in sel.evidence" :key="i"><li x-text="e"></li></template>
                            </ul>
                        </div>
                        <div x-show="sel.advice">
                            <h3 class="text-sm font-semibold mb-1">{{ __('Recommended action') }}</h3>
                            <p class="text-sm" x-text="sel.advice"></p>
                        </div>
                        <div x-show="sel.acknowledged" class="rounded-md bg-gray-100 dark:bg-gray-900 p-3 text-sm">
                            {{ __('Acknowledged by') }} <span x-text="sel.ack_by || '?'"></span>, <span x-text="sel.ack_at"></span>
                            <p x-show="sel.ack_comment" class="mt-1 italic" x-text="sel.ack_comment"></p>
                        </div>
                        <template x-if="canAck">
                            <div class="space-y-2">
                                <template x-if="!sel.acknowledged">
                                    <div class="space-y-2">
                                        <label for="ack-comment" class="block text-sm font-semibold">{{ __('Comment (kept with the alert and in the audit trail)') }}</label>
                                        <textarea id="ack-comment" x-model="comment" rows="3" maxlength="500"
                                            class="w-full text-sm rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                                            placeholder="{{ __('e.g. planned test by the IT cell, ticket 2211') }}"></textarea>
                                        <button type="button" @click="ack(sel, false)" :disabled="busy" class="text-sm font-medium px-4 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white">{{ __('Acknowledge') }}</button>
                                    </div>
                                </template>
                                <template x-if="sel.acknowledged">
                                    <button type="button" @click="ack(sel, true)" :disabled="busy" class="text-sm font-medium px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Take back the acknowledgement') }}</button>
                                </template>
                                <p x-show="error" class="text-sm text-red-600 dark:text-red-400" x-text="error"></p>
                            </div>
                        </template>
                        {{-- 3.2: block the source of this alert on its unit for a limited time --}}
                        <template x-if="(sel.blocks || []).length">
                            <div class="rounded-md border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 p-3 text-sm space-y-2">
                                <h3 class="font-semibold">{{ __('Blocked on this unit') }}</h3>
                                <template x-for="b in sel.blocks" :key="b.id">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span><span class="font-mono" x-text="b.ip"></span> {{ __('until') }} <span x-text="b.expires_at"></span><span x-show="b.by"> · <span x-text="b.by"></span></span></span>
                                        <template x-if="canAck"><button type="button" @click="unblock(sel, b)" :disabled="busy" class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Remove block') }}</button></template>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <template x-if="canAck && sel.can_block && (sel.block_ips || []).length">
                            <div class="rounded-md border border-gray-200 dark:border-gray-700 p-3 space-y-2">
                                <h3 class="text-sm font-semibold">{{ __('Block the source on this unit') }}</h3>
                                <div class="flex flex-wrap gap-2 items-end">
                                    <label class="text-xs">{{ __('Address') }}
                                        <select x-model="blockIp" class="block mt-1 text-sm font-mono rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                            <template x-for="ip in sel.block_ips" :key="ip"><option :value="ip" x-text="ip"></option></template>
                                        </select>
                                    </label>
                                    <label class="text-xs">{{ __('For') }}
                                        <select x-model="blockHours" class="block mt-1 text-sm rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                            <option value="1">1 {{ __('hour') }}</option><option value="4">4 {{ __('hours') }}</option>
                                            <option value="24">24 {{ __('hours') }}</option><option value="72">3 {{ __('days') }}</option>
                                            <option value="168">7 {{ __('days') }}</option><option value="720">30 {{ __('days') }}</option>
                                        </select>
                                    </label>
                                    <button type="button" @click="block(sel)" :disabled="busy || !blockIp" class="text-sm font-medium px-4 py-2 rounded-md bg-red-600 hover:bg-red-700 text-white">{{ __('Block IP') }}</button>
                                </div>
                                <p class="text-xs {{ $muted }}">{{ __('Traffic from the address is dropped on this unit at once and logged. DURG-CMS removes the block when the time is up. The comment above is kept with the block.') }}</p>
                                <p x-show="blockMsg" class="text-sm text-green-700 dark:text-green-400" x-text="blockMsg"></p>
                            </div>
                        </template>
                        <div class="flex flex-wrap gap-2">
                            <a :href="sel.unit_alerts_url" class="text-sm font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('All alerts of this unit') }}</a>
                            <template x-if="sel.ids_url"><a :href="sel.ids_url" class="text-sm font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('IDS events of this unit') }}</a></template>
                        </div>
                        <p class="text-xs {{ $muted }}">{{ __('An alert closes by itself when its condition is gone. Acknowledging it removes it from the counts and records who looked at it.') }}</p>
                    </div>
                </template>
            </aside>
        </div>
    </div>
</x-app-layout>
