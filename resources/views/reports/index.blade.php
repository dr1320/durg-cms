<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Security report') }}</h2>
    </x-slot>
    @php
        $q = fn ($extra) => array_filter(array_merge(['days' => $r['days'], 'company' => $companyId], $extra), fn ($v) => $v !== null);
        $url = $r['firewall'] ? fn ($extra = []) => route('firewall.report', [$r['firewall']] + $q($extra)) : fn ($extra = []) => route('reports.fleet', $q($extra));
    @endphp
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold">{{ $r['title'] }}</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $r['period_label'] }} · {{ $r['start']->toDateTimeString() }} – {{ $r['end']->toDateTimeString() }}</p>
                </div>
                <form method="GET" class="flex flex-wrap items-center gap-2">
                    <label for="rep-days" class="text-sm text-gray-500 dark:text-gray-400">{{ __('Period') }}</label>
                    <select id="rep-days" name="days" onchange="this.form.submit()" class="text-sm rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900">
                        @foreach (\App\Services\DurgReportBuilder::PERIODS as $d => $l)
                            <option value="{{ $d }}" @selected($r['days'] === $d)>{{ __($l) }}</option>
                        @endforeach
                    </select>
                    @if (!$r['firewall'] && count($companies) > 1)
                        <label for="rep-company" class="text-sm text-gray-500 dark:text-gray-400">{{ __('Group') }}</label>
                        <select id="rep-company" name="company" onchange="this.form.submit()" class="text-sm rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900">
                            <option value="">{{ __('All groups') }}</option>
                            @foreach ($companies as $cid => $cn)
                                <option value="{{ $cid }}" @selected($companyId === (int) $cid)>{{ $cn }}</option>
                            @endforeach
                        </select>
                    @endif
                    <a href="{{ $url(['format' => 'pdf']) }}" class="text-sm font-medium px-3 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white">{{ __('Download PDF') }}</a>
                    <a href="{{ $url(['format' => 'csv']) }}" class="text-sm font-medium px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Download CSV') }}</a>
                </form>
            </div>
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-5 overflow-x-auto">
                @include('reports._body', ['r' => $r, 'c' => [
                    'h2' => 'text-base font-semibold mt-6 mb-2 first:mt-0',
                    'table' => 'w-full text-sm border-collapse mb-2 min-w-[760px]',
                    'th' => 'text-left text-xs font-semibold text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-900 px-3 py-2 border border-gray-200 dark:border-gray-700',
                    'td' => 'px-3 py-2 border border-gray-200 dark:border-gray-700 align-top',
                    'note' => 'text-xs text-gray-500 dark:text-gray-400',
                    'sev_critical' => 'text-[11px] font-bold uppercase rounded px-1.5 py-0.5 bg-red-600 text-white',
                    'sev_high' => 'text-[11px] font-bold uppercase rounded px-1.5 py-0.5 bg-orange-400 text-gray-900',
                    'sev_warning' => 'text-[11px] font-bold uppercase rounded px-1.5 py-0.5 bg-yellow-300 text-gray-900',
                ]])
            </div>
            @if ($r['firewall'])
                {{-- DURG-CMS 3.2.0-rc10: reports made on the unit itself (manual and scheduled), collected hourly --}}
                <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-5 overflow-x-auto mt-6">
                    <h2 class="text-base font-semibold mb-1">{{ __('Reports made on the unit') }}</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">{{ __('Security reports from the unit\'s archive (manual and scheduled), collected every hour. Each was checked against its fingerprint when collected; the same SHA-256 is in the unit\'s system log.') }}</p>
                    @if (!empty($unitStatus['error']))
                        <p class="text-sm text-amber-700 dark:text-amber-400 mb-3">{{ __('Last collection') }} ({{ $unitStatus['at'] ?? '' }}): {{ $unitStatus['error'] }}</p>
                    @endif
                    <table class="w-full text-sm border-collapse min-w-[760px]">
                        <tr>
                            <th class="text-left text-xs font-semibold text-gray-500 bg-gray-50 dark:bg-gray-900 px-3 py-2 border border-gray-200 dark:border-gray-700">{{ __('Made') }}</th>
                            <th class="text-left text-xs font-semibold text-gray-500 bg-gray-50 dark:bg-gray-900 px-3 py-2 border border-gray-200 dark:border-gray-700">{{ __('Period') }}</th>
                            <th class="text-left text-xs font-semibold text-gray-500 bg-gray-50 dark:bg-gray-900 px-3 py-2 border border-gray-200 dark:border-gray-700">{{ __('By') }}</th>
                            <th class="text-left text-xs font-semibold text-gray-500 bg-gray-50 dark:bg-gray-900 px-3 py-2 border border-gray-200 dark:border-gray-700">{{ __('Fingerprint (SHA-256)') }}</th>
                            <th class="text-left text-xs font-semibold text-gray-500 bg-gray-50 dark:bg-gray-900 px-3 py-2 border border-gray-200 dark:border-gray-700"></th>
                        </tr>
                        @forelse ($unitReports as $u)
                            <tr>
                                <td class="px-3 py-2 border border-gray-200 dark:border-gray-700">{{ optional($u->generated_at)->format('Y-m-d H:i') }} UTC</td>
                                <td class="px-3 py-2 border border-gray-200 dark:border-gray-700">{{ optional($u->period_from)->format('Y-m-d') }} - {{ optional($u->period_to)->format('Y-m-d') }}</td>
                                <td class="px-3 py-2 border border-gray-200 dark:border-gray-700">{{ $u->source === 'scheduled' ? __('schedule') : $u->made_by }}</td>
                                <td class="px-3 py-2 border border-gray-200 dark:border-gray-700 font-mono text-xs">{{ $u->sha256 }}</td>
                                <td class="px-3 py-2 border border-gray-200 dark:border-gray-700"><a class="text-indigo-600 hover:underline" href="{{ route('firewall.unit-report', [$r['firewall'], $u]) }}">JSON</a></td>
                            </tr>
                        @empty
                            <tr><td class="px-3 py-2 border border-gray-200 dark:border-gray-700" colspan="5">{{ __('No report collected from this unit yet.') }}</td></tr>
                        @endforelse
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
