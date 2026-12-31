<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Exposure') }}</h2></x-slot>
    @php($tone = fn ($s) => $s >= 40 ? 'text-red-600 dark:text-red-400' : ($s >= 15 ? 'text-amber-700 dark:text-amber-300' : ''))
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <div class="flex flex-wrap items-center justify-between gap-3">@include('exposure._pack')<a class="pf-btn pf-btn-secondary" href="{{ route('exposure.blocks') }}">{{ __('Block an address') }}</a></div>
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-4 sm:p-6 overflow-x-auto">
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">{{ __('0 means that nothing was found, 100 is the most open. The score comes from the configuration only.') }}</p>
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700"><th class="px-2 sm:px-3 py-2">{{ __('Firewall') }}</th><th class="px-2 sm:px-3 py-2">{{ __('Score') }}</th><th class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ __('Main reason') }}</th><th class="px-2 sm:px-3 py-2">{{ __('Known vulnerabilities') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($units as $u)
                            @php($r = $rows[$u->id] ?? null)
                            @php($k = collect($r?->vulnerabilities)->where('kev', true)->count())
                            <tr><td class="px-2 sm:px-3 py-2"><a class="font-medium text-indigo-600 dark:text-indigo-400" href="{{ route('exposure.show', $u->id) }}">{{ $u->name }}</a></td>
                                <td class="px-2 sm:px-3 py-2 font-semibold {{ $tone($r?->score ?? 0) }}">{{ $r?->score ?? '-' }}</td><td class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ $r?->findings[0]['title'] ?? '-' }}</td>
                                <td class="px-2 sm:px-3 py-2">{{ $r?->vulnerabilities === null ? '-' : count($r->vulnerabilities) }}@if ($k) <span class="font-semibold text-red-600 dark:text-red-400">{{ $k }} {{ __('exploited') }}</span>@endif</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">{{ __('No firewalls yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
