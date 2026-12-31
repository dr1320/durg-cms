<x-app-layout>
    <x-slot name="header">
        <x-firewall-header title="{{ __('Capabilities') }}" :firewall="$firewall" />
    </x-slot>
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 text-gray-900 dark:text-gray-100">
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6">
                <dl class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm mb-5">
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Release') }}</dt><dd class="font-medium">{{ $firewall->platform_release ?? __('not known yet') }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Last verified') }}</dt><dd class="font-medium">{{ $firewall->platform_verified_at?->diffForHumans() ?? '-' }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Tier') }}</dt><dd class="font-medium">{{ $firewall->durg_tier ?? __('not enrolled') }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Lab unit') }}</dt><dd class="font-medium">{{ $firewall->is_lab ? __('yes') : __('no') }}</dd></div>
                </dl>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700"><th class="px-3 py-2">{{ __('Capability') }}</th><th class="px-3 py-2">{{ __('Access') }}</th><th class="px-3 py-2">{{ __('State') }}</th><th class="px-3 py-2">{{ __('Reason') }}</th></tr></thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach ($capabilities as $c)
                                <tr><td class="px-3 py-2 font-medium">{{ $c['label'] }}</td><td class="px-3 py-2">{{ $c['write'] ? __('changes') : __('reads') }}</td><td class="px-3 py-2">@include('capabilities._state', ['state' => $c['state']])</td><td class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ $c['reason'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-3">{{ $enforced ? __('Changes that are not "supported" are refused (on a lab unit, "untested" is allowed).') : __('For information only: untested changes are not refused at the moment.') }}</p>
            </div>
        </div>
    </div>
</x-app-layout>
