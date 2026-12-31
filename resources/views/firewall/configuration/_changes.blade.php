{{-- $changes from ConfigSemanticDiff::compare; secrets are already replaced by a fingerprint and shown as (hidden) --}}
@php
    $tone = ['added' => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200', 'removed' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
        'changed' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200'];
    $show = fn ($v) => \App\Services\ConfigSemanticDiff::show($v);
@endphp
@foreach (collect($changes)->groupBy('section') as $section => $list)
    <h4 class="mt-5 mb-2 text-sm font-semibold">{{ $section }} <span class="font-normal text-gray-500 dark:text-gray-400">({{ $list->count() }})</span></h4>
    <div class="divide-y divide-gray-100 dark:divide-gray-700 border border-gray-200 dark:border-gray-700 rounded-md">
        @foreach ($list->take(200) as $c)
            <details class="px-3 py-2 text-sm" @if ($list->count() <= 5) open @endif>
                <summary class="cursor-pointer">
                    <span class="text-xs font-medium rounded px-1.5 py-0.5 {{ $tone[$c['type']] }}">{{ $c['type'] }}</span>
                    <span class="font-medium ml-1">{{ $c['label'] !== '' ? $c['label'] : __('(no name)') }}</span>
                    <span class="text-xs text-gray-500 dark:text-gray-400 ml-1">{{ $c['list'] }}</span>
                </summary>
                @if ($c['fields'])
                    <div class="overflow-x-auto mt-2">
                        <table class="w-full text-xs">
                            <thead><tr class="text-left text-gray-500 dark:text-gray-400"><th class="py-1 pr-3 w-1/4">{{ __('Setting') }}</th><th class="py-1 pr-3">{{ __('Before') }}</th><th class="py-1">{{ __('After') }}</th></tr></thead>
                            <tbody>
                                @foreach ($c['fields'] as [$name, $old, $new])
                                    <tr class="align-top"><td class="py-1 pr-3 font-mono">{{ $name }}</td><td class="py-1 pr-3 font-mono break-all">{{ $show($old) }}</td><td class="py-1 font-mono break-all">{{ $show($new) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </details>
        @endforeach
    </div>
    @if ($list->count() > 200)
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('The first 200 are shown.') }}</p>
    @endif
@endforeach
