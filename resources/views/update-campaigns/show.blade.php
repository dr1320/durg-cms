<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ $c->name }}</h2></x-slot>
    @php
        $card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6';
        $granted = $approval && $approval->decision !== 'rejected';
    @endphp
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <div class="{{ $card }}">
                <div class="flex flex-wrap items-center gap-3 text-sm">@include('changes._status', ['status' => $c->status])<span>{{ __('Release') }} <span class="font-mono">{{ $c->pack->target() ?? $c->pack->name }}</span></span><span class="text-gray-500 dark:text-gray-400">{{ __('Made by') }} {{ $c->createdBy?->name ?? '-' }}, {{ $c->created_at->toDateTimeString() }}</span>@if ($c->force)<span>{{ __('Reinstall') }}</span>@endif @if ($c->window_only)<span>{{ __('Production only inside a maintenance window') }}</span>@endif</div>
                @if ($c->message)<p class="text-sm text-red-600 dark:text-red-400 mt-3">{{ $c->message }}</p>@endif
                @foreach ($decisions as $d)<p class="text-sm mt-2">@include('changes._status', ['status' => $d->decision]) {{ $d->decidedBy?->name ?? '-' }}, {{ $d->created_at->toDateTimeString() }}@if ($d->reason): {{ $d->reason }}@endif</p>@endforeach
                @if ($next && $needsApproval && ! $granted)
                    <p class="text-sm mt-4">{{ __('Next ring') }}: <strong>{{ __($next) }}</strong>. {{ __('Another administrator has to approve it.') }}</p>
                    <form method="POST" action="{{ route('campaigns.decide', $c) }}" class="mt-3 space-y-3 max-w-xl">
                        @csrf
                        <input type="hidden" name="hash" value="{{ $hash }}">
                        <div><label class="pf-label" for="reason">{{ __('Reason (needed for an override)') }}</label><input id="reason" name="reason" maxlength="500" class="pf-input"></div>
                        <div class="flex flex-wrap gap-2">
                            @if ($c->created_by !== $user->id)<button name="decision" value="approved" class="pf-btn pf-btn-primary">{{ __('Approve') }}</button>@endif
                            <button name="decision" value="rejected" class="pf-btn pf-btn-secondary">{{ __('Reject') }}</button>
                            @if ($approval?->decision !== 'rejected')<button name="decision" value="override" class="pf-btn pf-btn-secondary">{{ __('Emergency override') }}</button>@endif
                        </div>
                    </form>
                @elseif ($next)
                    <form method="POST" action="{{ route('campaigns.start', $c) }}" class="mt-4 space-y-3 max-w-xl">
                        @csrf
                        <input type="hidden" name="hash" value="{{ $hash }}"><input type="hidden" name="ring" value="{{ $next }}">
                        <div><label class="pf-label" for="phrase">{{ __('Type') }} <span class="font-mono">{{ $svc->phrase($c, $next) }}</span></label><input id="phrase" name="phrase" autocomplete="off" required class="pf-input"></div>
                        <button class="pf-btn pf-btn-primary">{{ __('Start') }} {{ __($next) }}</button>
                        <p class="pf-help-text">{{ __('These firewalls restart. A failure stops the campaign.') }}</p>
                    </form>
                @endif
                @if (in_array($c->status, ['open', 'stopped'], true))<form method="POST" action="{{ route('campaigns.cancel', $c) }}" class="mt-4">@csrf<button class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Cancel campaign') }}</button></form>@endif
            </div>
            @foreach ($rings as $ring => $units)
                <div class="{{ $card }}">
                    <h3 class="text-lg font-semibold mb-2">{{ __(ucfirst($ring)) }} <span class="text-sm font-normal text-gray-500 dark:text-gray-400">{{ $units->filter(fn ($u) => $svc->problem($u) === null)->count() }} / {{ $units->count() }} {{ __('healthy') }}</span></h3>
                    @foreach ($units as $u)
                        @php($why = $svc->problem($u))
                        <div class="flex flex-wrap items-center gap-3 py-2 text-sm border-t border-gray-100 dark:border-gray-700"><span class="font-medium">{{ $u->firewall->name }}</span>@include('changes._status', ['status' => $why === null ? 'done' : ($u->run?->state ?? 'not started')])@if ($why && $u->run)<span class="text-gray-500 dark:text-gray-400">{{ $why }}</span>@endif</div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
