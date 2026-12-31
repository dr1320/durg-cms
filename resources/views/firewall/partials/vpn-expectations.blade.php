{{-- DURG-CMS 3.3: VPN connections that must be up --}}
@php
    $vpn = $summary?->data['vpn'] ?? null;
    $wg = $expected->where('kind', 'wireguard');
    $peers = collect($vpn['peers'] ?? [])->keyBy('id');
    $list = $peers->map(fn ($p) => ['name' => $p['name'], 'state' => $p['state']])->union($wg->mapWithKeys(fn ($e) => [$e->peer => ['name' => $e->label, 'state' => __('not reported')]]));
@endphp
@if (Auth::user()->isAdmin() && ($vpn || $expected->isNotEmpty()))
    <form method="POST" action="{{ route('firewall.vpn-expected', $firewall) }}" class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 p-6 text-sm">
        @csrf
        <h3 class="text-lg font-semibold">{{ __('VPN connections that must be up') }}</h3>
        <p class="text-gray-500 dark:text-gray-400 mt-1 mb-3">{{ __('Select site-to-site connections. Leave out clients that connect only at times.') }}</p>
        <div class="space-y-2">
            @foreach ($list as $id => $p)
                <label class="flex items-center gap-2"><input type="checkbox" class="pf-checkbox" name="peers[]" value="{{ $id }}" @checked($wg->contains('peer', $id))> {{ $p['name'] }} <span class="text-xs text-gray-500 dark:text-gray-400">WireGuard, {{ $p['state'] }}</span></label>
            @endforeach
            <label class="flex items-center gap-2">{{ __('IPsec connections, at least') }} <input type="number" min="0" max="500" name="ipsec" class="pf-input !w-24" value="{{ $expected->firstWhere('kind', 'ipsec')?->minimum ?? 0 }}"> <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('now') }} {{ $vpn['ipsec_established'] ?? '-' }}</span></label>
        </div>
        <button class="pf-btn pf-btn-primary mt-4">{{ __('Save') }}</button>
    </form>
@endif
