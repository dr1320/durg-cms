<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Exposure') }}: {{ $fw->name }}</h2></x-slot>
    @php($card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6')
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <div class="{{ $card }}">
                @if ($x?->score === null)
                    <p class="text-sm">{{ __('There is no stored configuration of this firewall yet. The score is made with the next backup.') }}</p>
                @else
                    <h3 class="text-lg font-semibold">{{ __('Score') }} {{ $x->score }} / 100</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('Rules version') }} {{ $x->weights }}, {{ $x->scored_at->toDateTimeString() }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Not evaluated: whether an earlier rule already blocks the traffic, and the content of aliases.') }}</p>
                    @forelse ($x->findings as $f)
                        <div class="py-3 mt-2 border-t border-gray-100 dark:border-gray-700 text-sm"><p class="font-medium">+{{ $f['points'] }} {{ $f['title'] }}</p><p class="text-gray-500 dark:text-gray-400 break-words">{{ $f['reason'] }}</p><p class="mt-1">{{ $f['remedy'] }}</p></div>
                    @empty
                        <p class="text-sm mt-3">{{ __('Nothing found.') }}</p>
                    @endforelse
                @endif
            </div>
            <div class="{{ $card }}">
                <h3 class="text-lg font-semibold mb-1">{{ __('Known vulnerabilities of the installed packages') }}</h3>
                @include('exposure._pack')
                @if ($x?->vulnerabilities === null)
                    <p class="text-sm mt-3">{{ __('Not compared yet.') }}</p>
                @else
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('Order of work: first what attackers use (CISA KEV), then by the probability of an attack (EPSS). The base system is not covered, and a package may contain a correction without a newer version number.') }} {{ __('Package list of') }} {{ $x->packages_at?->toDateTimeString() }}.</p>
                    @forelse (array_slice($x->vulnerabilities, 0, 100) as $v)
                        <div class="py-3 mt-2 border-t border-gray-100 dark:border-gray-700 text-sm">
                            <p class="font-medium">{{ $v['package'] }} {{ $v['version'] }}@if ($v['kev']) <span class="text-xs font-medium rounded px-1.5 py-0.5 bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200">{{ $v['ransomware'] ? __('exploited, ransomware') : __('exploited') }}</span>@endif @if ($v['epss'] !== null)<span class="text-xs text-gray-500 dark:text-gray-400">EPSS {{ number_format($v['epss'] * 100, 1) }} %</span>@endif</p>
                            <p class="break-words">{{ $v['topic'] }}</p><p class="text-xs text-gray-500 dark:text-gray-400 break-words">{{ implode(', ', array_slice($v['cves'], 0, 10)) }}</p>
                        </div>
                    @empty
                        <p class="text-sm mt-3">{{ __('None in this pack.') }}</p>
                    @endforelse
                    @if (count($x->vulnerabilities) > 100)<p class="text-xs text-gray-500 dark:text-gray-400 mt-2">{{ __('The first 100 are shown.') }}</p>@endif
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
