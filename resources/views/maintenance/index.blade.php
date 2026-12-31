<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Maintenance windows') }}</h2></x-slot>
    @php($card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6')
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <form method="POST" action="{{ route('maintenance.store') }}" class="{{ $card }}">
                @csrf
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">{{ __('Alert mails are held during a window. Alerts are still recorded and shown; what is open at the end is mailed then.') }}</p>
                @if ($errors->any())<p class="text-sm text-red-600 dark:text-red-400 mb-2">{{ $errors->first() }}</p>@endif
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div><label class="pf-label" for="target">{{ __('For') }}</label>
                        <select id="target" name="target" class="pf-input">
                            @if ($global)<option value="fleet">{{ __('Whole fleet') }}</option>@endif
                            @foreach ($companies as $c)<option value="group:{{ $c->id }}" @selected(old('target') === "group:{$c->id}")>{{ __('Group') }} {{ $c->name }}</option>@endforeach
                            @foreach ($units as $u)<option value="unit:{{ $u->id }}" @selected(old('target', request('unit') ? 'unit:'.request('unit') : '') === "unit:{$u->id}")>{{ $u->name }}</option>@endforeach
                        </select></div>
                    <div><label class="pf-label" for="starts_at">{{ __('Start (empty: now)') }}</label><input id="starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at') }}" class="pf-input"><p class="pf-help-text mt-1">{{ config('app.timezone') }}</p></div>
                    <div><label class="pf-label" for="hours">{{ __('Hours') }}</label><input id="hours" type="number" step="0.25" min="0.25" max="{{ \App\Models\MaintenanceWindow::MAX_HOURS }}" name="hours" value="{{ old('hours', 2) }}" required class="pf-input"></div>
                    <div><label class="pf-label" for="reason">{{ __('Reason') }}</label><input id="reason" name="reason" value="{{ old('reason') }}" required maxlength="500" class="pf-input"></div>
                </div>
                <button class="pf-btn pf-btn-primary mt-4">{{ __('Save window') }}</button>
            </form>
            <div class="{{ $card }} overflow-x-auto">
                <table class="min-w-[760px] w-full text-sm">
                    <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700"><th class="px-3 py-2">{{ __('For') }}</th><th class="px-3 py-2">{{ __('Start') }}</th><th class="px-3 py-2">{{ __('End') }}</th><th class="px-3 py-2">{{ __('Reason') }}</th><th class="px-3 py-2">{{ __('By') }}</th><th class="px-3 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($windows as $w)
                            <tr class="{{ $w->ends_at->isPast() ? 'opacity-60' : '' }}"><td class="px-3 py-2 font-medium">{{ $w->target() }}</td><td class="px-3 py-2 whitespace-nowrap">{{ $w->starts_at->toDateTimeString() }}</td><td class="px-3 py-2 whitespace-nowrap">{{ $w->ends_at->toDateTimeString() }}</td><td class="px-3 py-2">{{ $w->reason }}</td><td class="px-3 py-2">{{ $w->createdBy?->name ?? '-' }}</td>
                                <td class="px-3 py-2 text-right">@if ($w->ends_at->isFuture())<form method="POST" action="{{ route('maintenance.end', $w->id) }}">@csrf<button class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 whitespace-nowrap">{{ $w->starts_at->isFuture() ? __('Cancel') : __('End now') }}</button></form>@endif</td></tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">{{ __('No maintenance windows.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
