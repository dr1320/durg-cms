<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Update campaigns') }}</h2></x-slot>
    @php($card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-4 sm:p-6')
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <a class="text-sm text-indigo-600 dark:text-indigo-400" href="{{ route('updates.index', 'firmware') }}">{{ __('Firmware packs') }}</a>
            <div class="{{ $card }} overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700"><th class="px-2 sm:px-3 py-2">{{ __('Campaign') }}</th><th class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ __('Release') }}</th><th class="px-2 sm:px-3 py-2">{{ __('Installed') }}</th><th class="px-2 sm:px-3 py-2">{{ __('Status') }}</th><th class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ __('By') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($campaigns as $c)
                            <tr><td class="px-2 sm:px-3 py-2"><a class="font-medium text-indigo-600 dark:text-indigo-400" href="{{ route('campaigns.show', $c) }}">{{ $c->name }}</a></td><td class="px-2 sm:px-3 py-2 font-mono hidden sm:table-cell">{{ $c->pack?->target() ?? '-' }}</td>
                                <td class="px-2 sm:px-3 py-2">{{ $c->units->filter(fn ($u) => $u->run?->state === 'installed')->count() }} / {{ $c->units->count() }}</td><td class="px-2 sm:px-3 py-2">@include('changes._status', ['status' => $c->status])</td><td class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ $c->createdBy?->name ?? '-' }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">{{ __('No campaigns yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-4">{{ $campaigns->links() }}</div>
            </div>
            <form method="POST" action="{{ route('campaigns.store') }}" class="{{ $card }}">
                @csrf
                <h3 class="text-lg font-semibold">{{ __('New campaign') }}</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1 mb-4">{{ __('Canary first, then pilot, then production. You start each ring yourself when the ring before it is installed and healthy. Both members of an HA pair belong in the same ring.') }}</p>
                @if ($errors->any())<p class="text-sm text-red-600 dark:text-red-400 mb-2">{{ $errors->first() }}</p>@endif
                @if ($packs->isEmpty())
                    <p class="text-sm">{{ __('Import a firmware pack first.') }}</p>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div><label class="pf-label" for="name">{{ __('Name') }}</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="150" class="pf-input"></div>
                        <div><label class="pf-label" for="pack">{{ __('Firmware pack') }}</label><select id="pack" name="pack" class="pf-input">@foreach ($packs as $p)<option value="{{ $p->id }}" @selected((int) old('pack') === $p->id)>{{ $p->target() ?? $p->name }}</option>@endforeach</select></div>
                    </div>
                    <div class="flex flex-wrap gap-5 mt-4 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" name="window_only" value="1" checked class="pf-checkbox">{{ __('Production only inside a maintenance window') }}</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="force" value="1" class="pf-checkbox">{{ __('Reinstall the same release') }}</label>
                    </div>
                    <div class="overflow-x-auto mt-4">
                        <table class="w-full text-sm">
                            <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700"><th class="px-2 sm:px-3 py-2">{{ __('Firewall') }}</th><th class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ __('Version') }}</th><th class="px-2 sm:px-3 py-2">{{ __('Ring') }}</th></tr></thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @foreach ($units as $u)
                                    @php($ring = old("rings.{$u->id}", $u->is_lab ? 'canary' : ''))
                                    <tr><td class="px-2 sm:px-3 py-2 font-medium">{{ $u->name }}@if ($u->is_lab) <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('lab') }}</span>@endif @if ($u->ha_role)<span class="text-xs text-gray-500 dark:text-gray-400">HA {{ $u->ha_role }}</span>@endif</td><td class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ $u->securitySummary?->data['product_version'] ?? '-' }}</td>
                                        <td class="px-2 sm:px-3 py-2"><select name="rings[{{ $u->id }}]" aria-label="{{ __('Ring of') }} {{ $u->name }}" class="pf-input min-w-[8rem]"><option value="">{{ __('not included') }}</option>@foreach (\App\Models\UpdateCampaign::RINGS as $r)<option value="{{ $r }}" @selected($ring === $r)>{{ __($r) }}</option>@endforeach</select></td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button class="pf-btn pf-btn-primary mt-4">{{ __('Save campaign') }}</button>
                @endif
            </form>
        </div>
    </div>
</x-app-layout>
