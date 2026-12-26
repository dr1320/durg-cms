<x-app-layout>
    <x-slot name="header">
        <x-firewall-header title="{{ __('CARP Status') }}" :firewall="$firewall" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-full mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative" role="alert">
                    <span class="block sm:inline">{{ session('success') }}</span>
                </div>
            @endif
            @if (session('error'))
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative" role="alert">
                    <span class="block sm:inline">{{ session('error') }}</span>
                </div>
            @endif

            {{-- Global CARP Settings --}}
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
                        <div>
                            <h3 class="text-lg font-medium">Global CARP Settings</h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Common Address Redundancy Protocol (CARP) failover cluster status.</p>
                        </div>
                                                    <a href="{{ route('system.high-avail-sync', $firewall) }}" class="inline-flex items-center px-3 py-1.5 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 rounded-md text-xs font-semibold hover:bg-indigo-100">
                                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path></svg>
                                Configure HA Sync
                            </a>
                        
                    </div>

                    @if(!empty($carpStatus['status_msg']))
                        <div class="mb-6 p-4 bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 rounded-lg">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center space-x-2">
                                    <span class="inline-block w-2.5 h-2.5 rounded-full {{ ($carpStatus['enable'] ?? false) ? 'bg-green-500' : 'bg-red-500' }}"></span>
                                    <span class="text-sm font-medium text-indigo-950 dark:text-indigo-200">{{ $carpStatus['status_msg'] }}</span>
                                </div>
                                @if(isset($carpStatus['demotion']))
                                    <span class="text-xs font-mono text-gray-500 dark:text-gray-400 bg-white dark:bg-gray-800 px-2 py-1 rounded border border-gray-200 dark:border-gray-700">
                                        Demotion: {{ $carpStatus['demotion'] }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endif

                    @php
                        $carpRows = $carpStatus['rows'] ?? [];
                        $carpStates = collect($carpRows)->pluck('status')->map(fn ($x) => strtoupper((string)$x))->unique()->values();
                        $carpRole = $carpStates->count() === 1 ? $carpStates->first() : ($carpStates->isEmpty() ? null : 'MIXED');
                    @endphp
                    <div class="mb-6 p-4 rounded-lg border {{ $carpRole === 'MASTER' ? 'bg-green-50 border-green-200 dark:bg-green-950/30 dark:border-green-800' : ($carpRole === 'BACKUP' ? 'bg-blue-50 border-blue-200 dark:bg-blue-950/30 dark:border-blue-800' : 'bg-amber-50 border-amber-200 dark:bg-amber-950/30 dark:border-amber-800') }}">
                        <p class="text-sm font-semibold">
                            @if($carpRole === 'MASTER') This firewall holds the shared addresses (MASTER on all {{ count($carpRows) }}).
                            @elseif($carpRole === 'BACKUP') This firewall is the standby (BACKUP on all {{ count($carpRows) }}).
                            @elseif($carpRole === 'MIXED') Split roles: some shared addresses are MASTER and some are not - check the links of both firewalls.
                            @else No CARP addresses reported by this firewall.
                            @endif
                        </p>
                        <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">Demotion: {{ $carpStatus['demotion'] ?? '0' }} · Maintenance mode: {{ !empty($carpStatus['maintenance_mode']) ? 'on' : 'off' }} · CARP: {{ !empty($carpStatus['enable']) ? 'enabled' : 'disabled' }}</p>
                        @if(count($carpRows))
                        <table class="w-full text-sm mt-3">
                            <thead class="text-xs uppercase text-gray-500"><tr><th class="text-left py-1">Interface</th><th class="text-left">VHID</th><th class="text-left">Address</th><th class="text-left">Skew</th><th class="text-left">State</th></tr></thead>
                            <tbody>
                            @foreach($carpRows as $row)
                                <tr><td class="py-1">{{ $row['interface'] ?? '' }}</td><td>{{ $row['vhid'] ?? '' }}</td><td>{{ $row['subnet'] ?? '' }}</td><td>{{ $row['advskew'] ?? '' }}</td>
                                    <td><span class="px-2 py-0.5 rounded text-xs font-semibold {{ strtoupper($row['status'] ?? '') === 'MASTER' ? 'bg-green-600 text-white' : (strtoupper($row['status'] ?? '') === 'BACKUP' ? 'bg-blue-600 text-white' : 'bg-amber-500 text-white') }}">{{ strtoupper($row['status_txt'] ?? $row['status'] ?? '?') }}</span></td></tr>
                            @endforeach
                            </tbody>
                        </table>
                        @endif
                    </div>

                    {{-- rc12: HA pair --}}
                    <div class="mb-6 p-4 rounded-lg border border-gray-200 dark:border-gray-700">
                        <h4 class="font-semibold mb-2">High-availability pair</h4>
                        @if($peer)
                            @php $pr = \App\Services\DurgHaPair::role($peerState ?? null); @endphp
                            <p class="text-sm">{{ $firewall->name }} is the <strong>{{ $firewall->ha_role }}</strong>,
                                <a class="underline" href="{{ route('status.carp', $peer) }}">{{ $peer->name }}</a> the {{ $peer->ha_role }}
                                (now {{ $pr ?? 'state not known' }}).</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Synchronised from the primary: {{ \App\Services\DurgHaPair::syncWords($firewall->ha_sync_items) }}.
                                DURG-CMS reads the CARP state of both every minute and raises alerts for split roles, no master, failover, lowered priority and maintenance.</p>
                            @if($haAlerts->count())
                                <ul class="mt-2 text-sm list-disc ml-5">
                                    @foreach($haAlerts as $al)
                                        <li><span class="font-semibold {{ $al->severity === 'critical' ? 'text-red-600' : ($al->severity === 'high' ? 'text-orange-600' : 'text-amber-600') }}">{{ ucfirst($al->severity) }}</span>
                                            {{ $al->title }}@if($al->firewall_id !== $firewall->id) ({{ $peer->name }})@endif</li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="text-sm text-green-700 dark:text-green-400 mt-2">No HA alert open.</p>
                            @endif
                        @else
                            <p class="text-sm text-gray-600 dark:text-gray-400">Not paired. Link this firewall with its HA partner so that DURG-CMS watches the pair, updates it in a safe order and warns on the secondary's synchronised pages.</p>
                        @endif
                        @if(!auth()->user()->isReadOnly())
                            <form action="{{ route('status.carp.pair', $firewall) }}" method="POST" class="mt-3 flex flex-wrap items-end gap-3">
                                @csrf
                                <div>
                                    <label for="peer_id" class="block text-xs text-gray-500 dark:text-gray-400">Partner</label>
                                    <select id="peer_id" name="peer_id" class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                                        <option value="">(not paired)</option>
                                        @foreach($pairCandidates as $c)
                                            <option value="{{ $c->id }}" {{ $peer && $peer->id === $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="role" class="block text-xs text-gray-500 dark:text-gray-400">This firewall is the</label>
                                    <select id="role" name="role" class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                                        <option value="primary" {{ ($firewall->ha_role ?? 'primary') === 'primary' ? 'selected' : '' }}>primary</option>
                                        <option value="secondary" {{ $firewall->ha_role === 'secondary' ? 'selected' : '' }}>secondary</option>
                                    </select>
                                </div>
                                <button type="submit" class="pf-btn pf-btn-secondary">Save pair</button>
                            </form>
                        @endif
                    </div>

                    <form action="{{ route('status.carp.update', $firewall) }}" method="POST" class="space-y-4"
                        data-name="{{ $firewall->name }}" data-enable="{{ !empty($carpStatus['enable']) ? 1 : 0 }}" data-maint="{{ !empty($carpStatus['maintenance_mode']) ? 1 : 0 }}"
                        onsubmit="return durgCarpConfirm(this);">
                        @csrf
                        <fieldset @if(auth()->user()->isReadOnly()) disabled @endif class="[&:disabled]:opacity-60 [&:disabled]:pointer-events-none">
                        <div class="flex items-center">
                            <input type="checkbox" id="enable" name="enable" class="pf-checkbox"
                                {{ ($carpStatus['enable'] ?? false) ? 'checked' : '' }}>
                            <label for="enable" class="ml-2 text-sm text-gray-700 dark:text-gray-300">Enable CARP</label>
                        </div>
                        <div class="flex items-center">
                            <input type="checkbox" id="maintenance_mode" name="maintenance_mode" class="pf-checkbox"
                                {{ ($carpStatus['maintenance_mode'] ?? false) ? 'checked' : '' }}>
                            <label for="maintenance_mode" class="ml-2 text-sm text-gray-700 dark:text-gray-300">Maintenance Mode</label>
                        </div>
                        </fieldset>
                        @if(!auth()->user()->isReadOnly())
                        <div>
                            <button type="submit" class="pf-btn pf-btn-primary">Save Settings</button>
                        </div>
                        @endif
                    </form>
                </div>
            </div>

            {{-- Virtual IPs --}}
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <h3 class="text-lg font-medium mb-4">Virtual IPs</h3>
                    <div class="overflow-x-auto relative shadow-md sm:rounded-lg">
                        <table class="w-full text-sm text-left text-gray-500 dark:text-gray-400">
                            <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                                <tr>
                                    <th scope="col" class="py-3 px-6">Type</th>
                                    <th scope="col" class="py-3 px-6">Interface</th>
                                    <th scope="col" class="py-3 px-6">Address</th>
                                    <th scope="col" class="py-3 px-6">VHID</th>
                                    <th scope="col" class="py-3 px-6">Description</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($virtualIps as $vip)
                                    <tr class="bg-white border-b dark:bg-gray-800 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600">
                                        <td class="py-4 px-6">{{ $vip['mode'] ?? 'N/A' }}</td>
                                        <td class="py-4 px-6">{{ strtoupper($vip['interface'] ?? '') }}</td>
                                        <td class="py-4 px-6">{{ $vip['subnet'] ?? '' }}/{{ $vip['subnet_bits'] ?? '' }}</td>
                                        <td class="py-4 px-6">{{ $vip['vhid'] ?? '-' }}</td>
                                        <td class="py-4 px-6">{{ $vip['descr'] ?? '' }}</td>
                                    </tr>
                                @empty
                                    <tr class="bg-white border-b dark:bg-gray-800 dark:border-gray-700">
                                        <td colspan="5" class="py-4 px-6 text-center">No Virtual IPs found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        // rc11: say what the change does before it is sent to the firewall
        function durgCarpConfirm(f) {
            const n = f.dataset.name, en = f.querySelector('#enable').checked, mt = f.querySelector('#maintenance_mode').checked;
            const was = { en: f.dataset.enable === '1', mt: f.dataset.maint === '1' }, msg = [];
            if (was.en && !en) msg.push('CARP will be switched OFF on ' + n + '. If it holds the shared addresses, the other firewall takes them over. If CARP is off on both firewalls, the shared addresses stop working.');
            if (!was.en && en) msg.push('CARP will be switched ON on ' + n + '. If it is the primary, it takes the shared addresses back.');
            if (!was.mt && mt) msg.push(n + ' goes into maintenance mode: it hands the shared addresses to the other firewall and stays standby until maintenance is switched off (also after a reboot).');
            if (was.mt && !mt) msg.push(n + ' leaves maintenance mode. If it is the primary, it takes the shared addresses back.');
            if (!msg.length) return true;
            return confirm(msg.join('\n\n') + '\n\nContinue?');
        }
    </script>
</x-app-layout>
