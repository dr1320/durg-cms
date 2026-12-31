<x-app-layout>
    <x-slot name="header">
        <x-firewall-header title="{{ __('Configuration history') }}" :firewall="$firewall" />
    </x-slot>
    @php($card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6')
    @php($btn = 'text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 whitespace-nowrap')
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <div class="{{ $card }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold">
                            @if ($error)
                                {{ __('The comparison failed') }}
                            @elseif (! $baseline?->snapshot)
                                {{ __('No approved baseline') }}
                            @elseif ($changes)
                                {{ trans_choice('{1} 1 difference from the approved baseline|[2,*] :count differences from the approved baseline', count($changes)) }}
                            @else
                                {{ __('No drift: the configuration matches the approved baseline') }}
                            @endif
                        </h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            @if ($baseline?->snapshot)
                                {{ __('Baseline of') }} {{ $baseline->snapshot->taken_at->toDateTimeString() }}, {{ __('approved by') }} {{ $baseline->approvedBy?->name ?? '-' }} ({{ $baseline->created_at->toDateTimeString() }}): {{ $baseline->note }}
                            @else
                                {{ __('Approve a version below as the baseline. DURG-CMS then reads the configuration every night and reports every difference.') }}
                            @endif
                        </p>
                        @if ($backup?->status === 'failed')
                            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ __('Last backup failed') }}: {{ $backup->error_message }}</p>
                        @endif
                        @if ($error)<p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ $error }}</p>@endif
                    </div>
                    <form method="POST" action="{{ route('firewall.configuration.check', $firewall) }}">@csrf<button class="pf-btn pf-btn-primary whitespace-nowrap">{{ __('Read now') }}</button></form>
                </div>
                @if ($changes)
                    @include('firewall.configuration._changes')
                @endif
            </div>

            <div class="{{ $card }}">
                <h3 class="text-lg font-semibold mb-3">{{ __('Versions') }}</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-[760px] w-full text-sm">
                        <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                            <th class="px-3 py-2">{{ __('Taken') }}</th><th class="px-3 py-2">{{ __('Last seen') }}</th><th class="px-3 py-2">{{ __('Reason') }}</th><th class="px-3 py-2">{{ __('Size') }}</th><th class="px-3 py-2">SHA-256</th><th class="px-3 py-2"></th></tr></thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @forelse ($snapshots as $i => $s)
                                <tr x-data="{ approve: false }">
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $s->taken_at->toDateTimeString() }}
                                        @if ($baseline?->config_snapshot_id === $s->id)<span class="ml-1 text-xs font-medium rounded px-1.5 py-0.5 bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200">{{ __('baseline') }}</span>@endif</td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $s->last_seen_at->diffForHumans() }}</td>
                                    <td class="px-3 py-2">{{ $s->reason }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ number_format($s->size_bytes / 1024, 1) }} KB</td>
                                    <td class="px-3 py-2 font-mono text-xs">{{ substr($s->sha256_hash, 0, 12) }}</td>
                                    <td class="px-3 py-2">
                                        <div class="flex flex-wrap justify-end gap-2" x-show="!approve">
                                            @if ($prev = $snapshots[$i + 1] ?? null)
                                                <a class="{{ $btn }}" href="{{ route('firewall.configuration.compare', [$firewall, $prev->id, $s->id]) }}">{{ __('Changes') }}</a>
                                            @endif
                                            <a class="{{ $btn }}" href="{{ route('firewall.configuration.download', [$firewall, $s->id]) }}" title="{{ __('The complete file, with passwords and keys') }}">{{ __('Download') }}</a>
                                            @if ($baseline?->config_snapshot_id !== $s->id)
                                                <button type="button" class="{{ $btn }}" @click="approve = true">{{ __('Approve as baseline') }}</button>
                                            @endif
                                        </div>
                                        <form method="POST" x-show="approve" style="display: none;" class="flex flex-wrap justify-end gap-2" action="{{ route('firewall.configuration.baseline', [$firewall, $s->id]) }}">
                                            @csrf
                                            <input name="note" required maxlength="500" class="pf-input !w-64 text-xs" placeholder="{{ __('Why is this configuration correct?') }}">
                                            <button class="pf-btn pf-btn-primary">{{ __('Approve') }}</button>
                                            <button type="button" class="{{ $btn }}" @click="approve = false">{{ __('Cancel') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">{{ __('No configuration yet. Press "Read now".') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-3">{{ __('The files are encrypted. The newest :n versions and the baseline are kept.', ['n' => config('durg-config.keep')]) }}</p>
            </div>

            @if ($history->count() > 1)
                <div class="{{ $card }}">
                    <h3 class="text-lg font-semibold mb-3">{{ __('Earlier approvals') }}</h3>
                    <ul class="text-sm space-y-1">
                        @foreach ($history->skip(1) as $h)
                            <li>{{ $h->created_at->toDateTimeString() }}, {{ $h->approvedBy?->name ?? '-' }}: {{ $h->note }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
