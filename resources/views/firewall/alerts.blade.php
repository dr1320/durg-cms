<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Alerts') }} · {{ $firewall->name }}</h2>
    </x-slot>
    {{-- DURG-CMS 3.0.0: the alerts of one firewall, with details (shared panel) and acknowledgement --}}
    @php
        $badge = fn ($s) => $s === 'critical' ? 'bg-red-600 text-white' : ($s === 'high' ? 'bg-orange-400 text-gray-900' : 'bg-yellow-300 text-gray-900');
    @endphp
    <div class="py-6" x-data="{ canAck: @js($canAcknowledge), busy: false,
        async ack(url, undo, comment) {
            if (this.busy) return; this.busy = true;
            const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ undo: !!undo, comment: comment || null }) });
            this.busy = false; if (r.ok) { window.location.reload(); } else { alert('Not saved (HTTP ' + r.status + ')'); }
        } }">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            @if ($window)
                <div class="p-3 rounded-md border border-amber-300 bg-amber-50 text-amber-900 dark:bg-amber-900/30 dark:border-amber-700 dark:text-amber-200 text-sm">
                    {{ __('Maintenance until') }} {{ $window->ends_at->toDateTimeString() }}: {{ $window->reason }}. {{ __('Alerts are recorded, mails are held.') }}
                </div>
            @endif
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2 text-sm">
                    @foreach (['critical', 'high', 'warning'] as $sv)
                        <span class="px-2.5 py-1 rounded-md font-semibold {{ $badge($sv) }}">{{ $counts[$sv] ?? 0 }} {{ $sv }}</span>
                    @endforeach
                    @if ($summary)
                        <span class="text-gray-500 dark:text-gray-400 self-center">{{ __('Security summary') }}: {{ $summary->source }}, {{ $summary->collected_at?->diffForHumans() ?? '-' }}</span>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach (['open' => 'Open', 'resolved' => 'Resolved', 'all' => 'All (90 days)'] as $k => $l)
                        <a href="{{ route('firewall.alerts', [$firewall, 'state' => $k]) }}" class="text-xs font-medium px-3 py-1.5 rounded-md border {{ $state === $k ? 'bg-indigo-600 text-white border-indigo-600' : 'border-gray-300 dark:border-gray-600' }}">{{ __($l) }}</a>
                    @endforeach
                    <a href="{{ route('firewall.report', $firewall) }}" class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Security report') }}</a>
                    <a href="{{ route('services.ids.index', $firewall) }}" class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('IDS alerts (raw)') }}</a>
                </div>
            </div>
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 overflow-x-auto">
                <table class="min-w-[900px] w-full text-sm">
                    <thead><tr class="text-left text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                        <th class="px-3 py-2">{{ __('Severity') }}</th><th class="px-3 py-2">{{ __('Alert') }}</th><th class="px-3 py-2">{{ __('First seen') }}</th><th class="px-3 py-2">{{ __('Last seen') }}</th><th class="px-3 py-2">{{ __('State') }}</th><th class="px-3 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($alerts as $a)
                            @php
                                $det = ['title' => $a->title, 'subtitle' => $firewall->name . ' · ' . $a->category, 'severity' => $a->severity,
                                    'fields' => [['First seen', $a->first_seen_at?->toDateTimeString()], ['Last seen', $a->last_seen_at?->toDateTimeString()],
                                        ['Count', $a->count], ['Rule', $a->rule_key], ['Resolved', $a->resolved_at?->toDateTimeString()],
                                        ['Acknowledged', $a->acknowledged_at ? ($a->acknowledgedBy?->name . ', ' . $a->acknowledged_at->toDateTimeString()) : null],
                                        ['Comment', $a->ack_comment], ['Detail', $a->detail]],
                                    'lines' => array_merge($a->evidence ?? [], ['History:'], $a->events->map(fn ($e) => $e->created_at?->toDateTimeString() . '  ' . $e->event
                                        . ($e->user ? ' by ' . $e->user->name : '') . ($e->detail ? ': ' . $e->detail : ''))->all()), 'note' => $a->advice,
                                    'links' => array_values(array_filter([
                                        str_starts_with($a->category, 'ids') || $a->category === 'ids' ? ['href' => route('services.ids.index', $firewall), 'label' => 'IDS alerts of this unit'] : null,
                                        ['href' => route('firewall.dashboard', $firewall), 'label' => 'Firewall dashboard'],
                                    ]))];
                            @endphp
                            <tr class="{{ $a->acknowledged_at || $a->resolved_at ? 'opacity-60' : '' }}">
                                <td class="px-3 py-2"><span class="text-[11px] font-bold uppercase rounded px-1.5 py-0.5 {{ $badge($a->severity) }}">{{ $a->severity }}</span></td>
                                <td class="px-3 py-2"><span class="font-medium">{{ $a->title }}</span>@if ($a->detail)<br><span class="text-xs text-gray-500 dark:text-gray-400">{{ $a->detail }}</span>@endif</td>
                                <td class="px-3 py-2 whitespace-nowrap">{{ $a->first_seen_at?->toDateTimeString() }}</td>
                                <td class="px-3 py-2 whitespace-nowrap">{{ $a->last_seen_at?->diffForHumans() }}</td>
                                <td class="px-3 py-2 whitespace-nowrap">{{ $a->resolved_at ? __('resolved') : ($a->acknowledged_at ? __('acknowledged') : __('open')) }}</td>
                                <td class="px-3 py-2 whitespace-nowrap text-right space-x-1">
                                    @if (!$a->resolved_at)
                                        <template x-if="canAck">
                                            <button type="button" :disabled="busy" @click="ack(@js(route('alerts.acknowledge', $a)), @js((bool) $a->acknowledged_at))" class="text-xs px-2.5 py-1 rounded-md border border-gray-300 dark:border-gray-600">{{ $a->acknowledged_at ? __('Take back') : __('Acknowledge') }}</button>
                                        </template>
                                    @endif
                                    <button type="button" @click="$store.details.show(@js($det))" class="text-xs px-2.5 py-1 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white">{{ __('Details') }}</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">{{ __('No alerts.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('firewall.partials.vpn-expectations')
        </div>
    </div>
</x-app-layout>
