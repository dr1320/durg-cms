<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Block an address on many firewalls') }}</h2></x-slot>
    @php($card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6')
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <form method="POST" action="{{ route('exposure.blocks.store') }}" class="{{ $card }}" x-data="{ target: @js(old('target', $targets->keys()->first())), phrases: @js($targets->map(fn ($t) => $t['phrase'])) }">
                @csrf
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">{{ __('For emergencies: it acts at once and is listed for a later review under Changes.') }}</p>
                @if ($errors->any())<p class="text-sm text-red-600 dark:text-red-400 mb-2">{{ $errors->first() }}</p>@endif
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div><label class="pf-label" for="ip">{{ __('Address') }}</label><input id="ip" name="ip" value="{{ old('ip') }}" required class="pf-input"></div>
                    <div><label class="pf-label" for="target">{{ __('On') }}</label><select id="target" name="target" x-model="target" class="pf-input">@foreach ($targets as $k => $t)<option value="{{ $k }}">{{ $t['name'] }}</option>@endforeach</select></div>
                    <div><label class="pf-label" for="hours">{{ __('Hours') }}</label><select id="hours" name="hours" class="pf-input">@foreach ($hours as $h)<option value="{{ $h }}" @selected((int) old('hours', 24) === $h)>{{ $h }}</option>@endforeach</select></div>
                    <div><label class="pf-label" for="reason">{{ __('Reason') }}</label><input id="reason" name="reason" value="{{ old('reason') }}" required minlength="5" maxlength="400" class="pf-input"></div>
                    <div><label class="pf-label" for="phrase">{{ __('Type') }} <span class="font-mono" x-text="phrases[target]">{{ $targets->first()['phrase'] ?? '' }}</span></label><input id="phrase" name="phrase" autocomplete="off" required class="pf-input"></div>
                </div>
                <button class="pf-btn pf-btn-primary mt-4">{{ __('Block now') }}</button>
            </form>
            <div class="{{ $card }}">
                @forelse ($blocks as $b)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2 text-sm border-b border-gray-100 dark:border-gray-700 {{ $b->ended() ? 'opacity-60' : '' }}">
                        <span class="break-words"><span class="font-mono font-medium">{{ $b->ip }}</span> &middot; {{ $b->company?->name ?? __('Whole fleet') }} &middot; {{ $b->ended() ? __('ended') : __('until').' '.$b->expires_at->toDateTimeString().', '.__('active on').' '.$b->set_count }} &middot; {{ $b->reason }} &middot; {{ $b->createdBy?->name ?? '-' }}</span>
                        @if (! $b->ended())<form method="POST" action="{{ route('exposure.blocks.remove', $b->id) }}">@csrf<button class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Release') }}</button></form>@endif
                    </div>
                @empty
                    <p class="text-sm text-center text-gray-500 dark:text-gray-400 py-6">{{ __('No blocks yet.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
