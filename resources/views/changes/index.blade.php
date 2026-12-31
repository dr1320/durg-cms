<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Changes') }}</h2></x-slot>
    @php($card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-4 sm:p-6')
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            @if ($overrides->isNotEmpty())
                <div class="{{ $card }}">
                    <h3 class="text-lg font-semibold mb-2">{{ __('Emergency actions to review') }}</h3>
                    @foreach ($overrides as $o)
                        <div class="flex flex-wrap items-center justify-between gap-3 py-2 text-sm border-t border-gray-100 dark:border-gray-700">
                            <span>{{ $o->created_at->toDateTimeString() }} &middot; {{ $o->decidedBy?->name ?? '-' }} &middot; {{ $o->subject_type }} {{ $o->subject_id }}: {{ $o->reason }}</span>
                            <form method="POST" action="{{ route('changes.review', $o->id) }}">@csrf<button class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Reviewed') }}</button></form>
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="{{ $card }} overflow-x-auto">
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">{{ __('Changes to aliases, firewall rules and NAT are planned first and sent when you push the plan.') }}</p>
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700"><th class="px-2 sm:px-3 py-2">{{ __('Change') }}</th><th class="px-2 sm:px-3 py-2">{{ __('Firewalls') }}</th><th class="px-2 sm:px-3 py-2">{{ __('Status') }}</th><th class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ __('By') }}</th><th class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ __('Made') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($plans as $p)
                            <tr><td class="px-2 sm:px-3 py-2"><a class="font-medium text-indigo-600 dark:text-indigo-400" href="{{ route('changes.show', $p) }}">{{ $p->title }}</a></td>
                                <td class="px-2 sm:px-3 py-2">{{ $p->targets->count() === 1 ? $p->targets[0]->firewall?->name : $p->targets->count() }}</td>
                                <td class="px-2 sm:px-3 py-2">@include('changes._status', ['status' => $p->expired() ? 'expired' : $p->status])</td>
                                <td class="px-2 sm:px-3 py-2 hidden sm:table-cell">{{ $p->createdBy?->name ?? '-' }}</td><td class="px-2 sm:px-3 py-2 whitespace-nowrap hidden sm:table-cell">{{ $p->created_at->toDateTimeString() }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">{{ __('No changes yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-4">{{ $plans->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
