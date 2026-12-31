<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ $plan->title }}</h2></x-slot>
    @php
        $card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6';
        $open = $plan->status === 'ready' && ! $plan->expired();
        $busy = in_array($plan->status, ['preparing', 'pushing'], true);
        $granted = $approval && $approval->decision !== 'rejected';
    @endphp
    @if ($busy)<script>setTimeout(() => location.reload(), 4000)</script>@endif
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <div class="{{ $card }}">
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    @include('changes._status', ['status' => $plan->expired() ? 'expired' : $plan->status])
                    <span class="text-gray-500 dark:text-gray-400">{{ __('Made by') }} {{ $plan->createdBy?->name ?? '-' }}, {{ $plan->created_at->toDateTimeString() }}@if ($open), {{ __('valid until') }} {{ $plan->expires_at->toDateTimeString() }}@endif</span>
                    @if ($plan->pushed_at)<span class="text-gray-500 dark:text-gray-400">{{ __('Pushed by') }} {{ $plan->pushedBy?->name ?? '-' }}, {{ $plan->pushed_at->toDateTimeString() }}</span>@endif
                </div>
                @foreach ((array) session('bulk_results') as $r)<p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ $r }}</p>@endforeach
                @if ($plan->status === 'preparing')<p class="text-sm mt-3">{{ __('Reading the configuration of the firewalls. Nothing has been sent.') }}</p>@endif
                @if ($plan->status === 'refused')<p class="text-sm text-red-600 dark:text-red-400 mt-3">{{ __('This plan cannot be pushed; the reasons are below. Nothing has been sent.') }}</p>@endif
                @foreach ($decisions as $d)
                    <p class="text-sm mt-2">@include('changes._status', ['status' => $d->decision]) {{ $d->decidedBy?->name ?? '-' }}, {{ $d->created_at->toDateTimeString() }}@if ($d->reason): {{ $d->reason }}@endif</p>
                @endforeach

                @if ($open)
                    @if ($needsApproval && ! $granted)
                        <p class="text-sm mt-4">{{ $plan->targets->count() > 1 ? __('This changes several firewalls: another administrator has to approve it.') : __('This may affect the management connection: another administrator has to approve it.') }}</p>
                        @if ($user->isAdmin())
                            <form method="POST" action="{{ route('changes.decide', $plan) }}" class="mt-3 space-y-3 max-w-xl">
                                @csrf
                                <input type="hidden" name="hash" value="{{ $plan->hash }}">
                                <div><label class="pf-label" for="reason">{{ __('Reason (needed for an override)') }}</label><input id="reason" name="reason" maxlength="500" class="pf-input"></div>
                                <div class="flex flex-wrap gap-2">
                                    @if ($plan->created_by !== $user->id)<button name="decision" value="approved" class="pf-btn pf-btn-primary">{{ __('Approve') }}</button>@endif
                                    <button name="decision" value="rejected" class="pf-btn pf-btn-secondary">{{ __('Reject') }}</button>
                                    @if ($user->isGlobalAdmin() && $approval?->decision !== 'rejected')<button name="decision" value="override" class="pf-btn pf-btn-secondary">{{ __('Emergency override') }}</button>@endif
                                </div>
                                @if ($user->isGlobalAdmin())<p class="pf-help-text">{{ __('Use the override only when no second administrator is available. It is logged and reviewed afterwards.') }}</p>@endif
                            </form>
                        @endif
                    @elseif (! $user->isReadOnly())
                        <form method="POST" action="{{ route('changes.push', $plan) }}" class="mt-4 space-y-3 max-w-xl">
                            @csrf
                            <input type="hidden" name="hash" value="{{ $plan->hash }}">
                            @if ($plan->phrase())<div><label class="pf-label" for="phrase">{{ __('Type') }} <span class="font-mono">{{ $plan->phrase() }}</span></label><input id="phrase" name="phrase" autocomplete="off" required class="pf-input"></div>@endif
                            <button class="pf-btn pf-btn-primary">{{ __('Push') }}</button>
                            <p class="pf-help-text">{{ $plan->targets->every(fn ($t) => $t->firewall?->offers('safeapply')) ? __('A firewall that DURG-CMS cannot reach after the push takes the change back by itself.') : __('No automatic rollback: at least one of these firewalls runs a build before 144.') }}</p>
                        </form>
                    @endif
                @endif
                @if (in_array($plan->status, ['preparing', 'ready', 'refused'], true) && ! $user->isReadOnly())
                    <form method="POST" action="{{ route('changes.cancel', $plan) }}" class="mt-3">@csrf<button class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Cancel this plan') }}</button></form>
                @endif
            </div>

            @foreach ($plan->targets as $t)
                <div class="{{ $card }}">
                    <div class="flex flex-wrap items-center gap-3"><h3 class="text-lg font-semibold">{{ $t->firewall?->name }}</h3>@include('changes._status', ['status' => $t->status])</div>
                    @if ($t->message)<p class="text-sm mt-2">{{ $t->message }}</p>@endif
                    @foreach ($t->refusals ?? [] as $r)<p class="text-sm text-red-600 dark:text-red-400 mt-2">{{ $r }}</p>@endforeach
                    @foreach ($t->warnings ?? [] as $r)<p class="text-sm text-amber-700 dark:text-amber-300 mt-2">{{ $r }}</p>@endforeach
                    @if ($t->changes)@include('firewall.configuration._changes', ['changes' => $t->changes])@endif
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
