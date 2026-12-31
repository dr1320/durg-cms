<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Capabilities and drift') }}</h2></x-slot>
    @php($card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6')
    @php($btn = 'text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 whitespace-nowrap')
    @php($refused = $units->where('refused', '>', 0)->count())
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <div class="{{ $card }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold">{{ __('Refuse untested changes') }}: {{ $enforced ? __('on') : __('off') }}</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            {{ __('When on, DURG-CMS changes a firewall only if its release is on the tested list and was verified recently. Lab units also accept untested releases. Emergency IP blocks, updates, restarts and diagnostics always work.') }}
                            @if (! $enforced && $refused) <strong>{{ trans_choice('{1} Now it would refuse changes on 1 firewall.|[2,*] Now it would refuse changes on :count firewalls.', $refused) }}</strong> @endif
                        </p>
                    </div>
                    <form method="POST" action="{{ route('capabilities.enforce') }}">@csrf<input type="hidden" name="on" value="{{ $enforced ? 0 : 1 }}"><button class="{{ $enforced ? $btn : 'pf-btn pf-btn-primary' }}">{{ $enforced ? __('Switch off') : __('Switch on') }}</button></form>
                </div>
            </div>

            <div class="{{ $card }}">
                <h3 class="text-lg font-semibold mb-3">{{ __('Tested releases') }}</h3>
                @if ($errors->any())<p class="text-sm text-red-600 dark:text-red-400 mb-2">{{ $errors->first() }}</p>@endif
                <ul class="text-sm space-y-2 mb-4">
                    @forelse ($tested as $t)
                        <li class="flex flex-wrap items-center gap-2"><span class="font-mono font-medium">{{ $t->release }}</span><span class="text-gray-500 dark:text-gray-400">{{ $t->note }} ({{ $t->approvedBy?->name ?? '-' }}, {{ $t->created_at->toDateString() }})</span>
                            <form method="POST" action="{{ route('capabilities.releases.destroy', $t) }}">@csrf @method('DELETE')<button class="{{ $btn }}">{{ __('Remove') }}</button></form></li>
                    @empty
                        <li class="text-gray-500 dark:text-gray-400">{{ __('None yet. Test a release on a lab unit, then add it here.') }}</li>
                    @endforelse
                </ul>
                <form method="POST" action="{{ route('capabilities.releases.store') }}" class="flex flex-wrap gap-2 items-center">
                    @csrf
                    <input name="release" list="releases" required maxlength="60" value="{{ old('release') }}" class="pf-input !w-44" placeholder="{{ __('Release') }}">
                    <datalist id="releases">@foreach ($releases as $r => $n)<option value="{{ $r }}">{{ $n }}</option>@endforeach</datalist>
                    <input name="note" required maxlength="500" value="{{ old('note') }}" class="pf-input !w-80 max-w-full" placeholder="{{ __('What was tested, and on which unit?') }}">
                    <button class="pf-btn pf-btn-primary">{{ __('Add') }}</button>
                </form>
            </div>

            <div class="{{ $card }}">
                <h3 class="text-lg font-semibold mb-3">{{ __('Firewalls') }}</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-[860px] w-full text-sm">
                        <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700"><th class="px-3 py-2">{{ __('Firewall') }}</th><th class="px-3 py-2">{{ __('Release') }}</th><th class="px-3 py-2">{{ __('Capabilities') }}</th><th class="px-3 py-2">{{ __('Drift') }}</th><th class="px-3 py-2">{{ __('Lab unit') }}</th></tr></thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @forelse ($units as $u)
                                <tr>
                                    <td class="px-3 py-2"><a class="font-medium text-indigo-600 dark:text-indigo-400" href="{{ route('firewall.capabilities', $u['fw']) }}">{{ $u['fw']->name }}</a><br><span class="text-xs text-gray-500 dark:text-gray-400">{{ $u['fw']->company?->name }}</span></td>
                                    <td class="px-3 py-2">{{ $u['fw']->platform_release ?? '-' }}<br><span class="text-xs text-gray-500 dark:text-gray-400">{{ $u['fw']->platform_verified_at?->diffForHumans() }}</span></td>
                                    <td class="px-3 py-2"><div class="flex flex-wrap gap-1">@foreach ($u['states'] as $state => $n)@include('capabilities._state')@endforeach</div>@if ($u['reason'])<span class="text-xs text-gray-500 dark:text-gray-400">{{ $u['reason'] }}</span>@endif</td>
                                    <td class="px-3 py-2"><a class="text-indigo-600 dark:text-indigo-400" href="{{ route('firewall.configuration.index', $u['fw']) }}">{{ $u['fw']->configDrift ? trans_choice('{0} none|{1} 1 difference|[2,*] :count differences', $u['fw']->configDrift->changes) : __('no baseline') }}</a></td>
                                    <td class="px-3 py-2"><form method="POST" action="{{ route('capabilities.lab', $u['fw']) }}" class="flex items-center gap-2">@csrf<input type="hidden" name="on" value="{{ $u['fw']->is_lab ? 0 : 1 }}">{{ $u['fw']->is_lab ? __('yes') : __('no') }}<button class="{{ $btn }}">{{ $u['fw']->is_lab ? __('Unmark') : __('Mark') }}</button></form></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">{{ __('No firewalls.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
