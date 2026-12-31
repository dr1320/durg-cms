<x-app-layout>
    <x-slot name="header">
        <x-firewall-header title="{{ __('Configuration changes') }}" :firewall="$firewall" />
    </x-slot>
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 text-gray-900 dark:text-gray-100">
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h3 class="text-lg font-semibold">{{ $a->taken_at->toDateTimeString() }} &rarr; {{ $b->taken_at->toDateTimeString() }}</h3>
                    <a class="text-sm text-indigo-600 dark:text-indigo-400" href="{{ route('firewall.configuration.index', $firewall) }}">{{ __('Configuration history') }}</a>
                </div>
                @if ($error)
                    <p class="text-sm text-red-600 dark:text-red-400 mt-3">{{ $error }}</p>
                @elseif (! $changes)
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-3">{{ __('The settings are the same; only the time or user of the last save, or a screen layout, differs.') }}</p>
                @else
                    @include('firewall.configuration._changes')
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
