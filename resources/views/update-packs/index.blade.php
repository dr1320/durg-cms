<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Updates') }}: {{ __($label) }}</h2>
    </x-slot>
    @php
        $card = 'bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700';
        $muted = 'text-gray-500 dark:text-gray-400';
        $fw = $kind === 'firmware';
        $age = fn ($d) => $d === null ? '–' : $d . ' ' . ($d === 1 ? __('day') : __('days'));
        $ageClass = fn ($d) => $d === null ? $muted : ($d > 30 ? 'text-red-600 dark:text-red-400 font-semibold' : ($d > 7 ? 'text-orange-600 dark:text-orange-400' : ''));
        $stateClass = ['installed' => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200',
            'failed' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
            'staged' => 'bg-yellow-100 text-yellow-900 dark:bg-yellow-900/40 dark:text-yellow-100'];
        $tab = fn ($k) => 'px-3 py-1.5 text-sm rounded-md ' . ($k === $kind ? 'bg-indigo-600 text-white' : 'border border-gray-300 dark:border-gray-600');
    @endphp
    <div class="py-6">
        <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 space-y-5 text-gray-900 dark:text-gray-100">
            <nav class="flex gap-2" aria-label="{{ __('Update kinds') }}">
                <a href="{{ route('updates.index', 'signatures') }}" class="{{ $tab('signatures') }}" @if(!$fw) aria-current="page" @endif>{{ __('Signature packs') }}</a>
                <a href="{{ route('updates.index', 'firmware') }}" class="{{ $tab('firmware') }}" @if($fw) aria-current="page" @endif>{{ __('Firmware updates') }}</a>
                <a href="{{ route('campaigns.index') }}" class="{{ $tab('campaigns') }}">{{ __('Update campaigns') }}</a>
            </nav>

            <p class="text-sm {{ $muted }} max-w-4xl">
                @if ($fw)
                    {{ __('Air-gapped units get new DURG-FW releases from here. Make an update pack with durg-updatepack.sh after the build (the sets signed with your repository key), carry it to the DURG-CMS host on verified media and import it there:') }}
                    <code class="font-mono text-gray-800 dark:text-gray-200">sudo durgctl fwpack-import DURG-FW-&lt;release&gt;-update-amd64.tar</code>.
                    {{ __('Each unit checks the pack, refuses an older release, verifies every set signature against the repository keys it trusts, and stages the update. It is installed when the unit reboots - at once, or at a time you choose.') }}
                    {{ __('From here firmware goes only to lab units; use an update campaign for all others.') }}
                @else
                    {{ __('Air-gapped units get new IDS/IPS rules and antivirus signatures from here. Make a pack with durg-sigpack.sh on the connected side, carry it to the DURG-CMS host on verified media and import it there:') }}
                    <code class="font-mono text-gray-800 dark:text-gray-200">sudo durgctl sigpack-import PACK.tgz</code>.
                    {{ __('Each unit checks every file of the pack before installing it, and reloads IDS and antivirus.') }}
                @endif
            </p>

            @if (session('success'))
                <div class="rounded-md bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800 p-3 text-sm">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 p-3 text-sm">{{ $errors->first() }}</div>
            @endif

            <section class="{{ $card }}" aria-labelledby="packs-title">
                <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                    <h3 id="packs-title" class="font-semibold">{{ __('Imported packs') }}</h3>
                </div>
                @forelse ($packs as $pack)
                    <div class="px-4 py-4 border-b border-gray-100 dark:border-gray-700 space-y-3" x-data="{ scope: 'all' }">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold break-all">{{ $pack->name }}</p>
                                <p class="text-xs {{ $muted }}">{{ $pack->summary() ?: __('no details') }}</p>
                                <p class="text-xs {{ $muted }} font-mono break-all">SHA-256 {{ $pack->sha256 }} · {{ number_format($pack->size / 1048576, 1) }} MB · {{ __('imported') }} {{ $pack->created_at?->toDateTimeString() }}</p>
                            </div>
                            <form method="POST" action="{{ route('updates.destroy', [$kind, $pack]) }}" onsubmit="return confirm(@js(__('Delete this pack from DURG-CMS? Units keep what they installed.')))">
                                @csrf @method('DELETE')
                                <button class="text-xs font-medium px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600">{{ __('Delete') }}</button>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('updates.push', [$kind, $pack]) }}" class="flex flex-wrap items-end gap-3"
                              onsubmit="return confirm(@js($fw ? __('Push this firmware update now? Units with Reboot ticked restart within minutes.') : __('Push this pack now? Each unit reloads IDS and antivirus when it is installed.')))">
                            @csrf
                            <label class="text-xs">{{ __('Push to') }}
                                <select name="scope" x-model="scope" class="block mt-1 text-sm rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900">
                                    <option value="all">{{ $fw ? __('All units (only when all are lab units)') : __('All units') }}</option>
                                    <option value="company">{{ __('The units of one group') }}</option>
                                    <option value="units">{{ __('Units ticked below') }}</option>
                                </select>
                            </label>
                            <label class="text-xs" x-show="scope === 'company'">{{ __('Group') }}
                                <select name="company_id" class="block mt-1 text-sm rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900">
                                    @foreach ($companies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                                </select>
                            </label>
                            @if ($fw)
                                <label class="text-xs flex items-center gap-1.5 pb-2"><input type="checkbox" name="reboot" value="1" class="rounded border-gray-300 dark:border-gray-600 dark:bg-gray-900"> {{ __('Reboot when staged') }}</label>
                                <label class="text-xs flex items-center gap-1.5 pb-2"><input type="checkbox" name="force" value="1" class="rounded border-gray-300 dark:border-gray-600 dark:bg-gray-900"> {{ __('Reinstall the same release') }}</label>
                            @endif
                            <input type="hidden" name="units[]" value="0" x-bind:disabled="scope !== 'units'">
                            <button class="text-sm font-medium px-4 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white"
                                    @click="$el.form.querySelectorAll('input.unit-pick').forEach(n => n.remove());
                                        if (scope === 'units') { document.querySelectorAll('input[name=pick]:checked').forEach(c => { const i = document.createElement('input');
                                        i.type = 'hidden'; i.name = 'units[]'; i.value = c.value; i.className = 'unit-pick'; $el.form.appendChild(i); }); }">
                                {{ __('Push') }}</button>
                        </form>
                    </div>
                @empty
                    <p class="px-4 py-8 text-center text-sm {{ $muted }}">{{ __('No pack imported yet.') }}</p>
                @endforelse
            </section>

            <section class="{{ $card }} overflow-x-auto" aria-labelledby="units-title">
                <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h3 id="units-title" class="font-semibold">{{ __('Units') }}@if ($fw && $baseline) <span class="text-xs font-normal {{ $muted }}">· {{ __('baseline') }} {{ $baseline }}</span>@endif</h3>
                    <a href="{{ route('updates.index', $kind) }}" class="text-xs underline">{{ __('Refresh') }}</a>
                </div>
                <table class="min-w-full text-sm">
                    <thead class="text-xs uppercase {{ $muted }}">
                        <tr class="text-left">
                            <th class="px-3 py-2"><span class="sr-only">{{ __('Select') }}</span></th>
                            <th class="px-3 py-2">{{ __('Unit') }}</th>
                            <th class="px-3 py-2">{{ __('Group') }}</th>
                            @if ($fw)
                                <th class="px-3 py-2">{{ __('DURG-FW version') }}</th>
                            @else
                                <th class="px-3 py-2">{{ __('IDS rules age') }}</th>
                                <th class="px-3 py-2">{{ __('Antivirus age') }}</th>
                            @endif
                            <th class="px-3 py-2">{{ __('Last update') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($units as $u)
                            <tr>
                                <td class="px-3 py-2">
                                    @if (!$u['monitor'])<input type="checkbox" name="pick" value="{{ $u['id'] }}" aria-label="{{ $u['name'] }}" class="rounded border-gray-300 dark:border-gray-600 dark:bg-gray-900">@endif
                                </td>
                                <td class="px-3 py-2 font-mono">{{ $u['name'] }}@if ($u['monitor']) <span class="text-[11px] {{ $muted }}">({{ __('monitor tier') }})</span>@endif</td>
                                <td class="px-3 py-2">{{ $u['company'] ?? '–' }}</td>
                                @if ($fw)
                                    <td class="px-3 py-2 {{ $baseline && $u['version'] && $u['version'] !== $baseline ? 'text-orange-600 dark:text-orange-400' : '' }}">{{ $u['version'] ?? '–' }}</td>
                                @else
                                    <td class="px-3 py-2 {{ $ageClass($u['ids_age']) }}">{{ $age($u['ids_age']) }}</td>
                                    <td class="px-3 py-2 {{ $ageClass($u['av_age']) }}">{{ $age($u['av_age']) }}</td>
                                @endif
                                <td class="px-3 py-2">
                                    @if ($p = $u['push'])
                                        <span class="text-[11px] font-medium px-1.5 py-0.5 rounded {{ $stateClass[$p['state']] ?? 'bg-gray-200 dark:bg-gray-700' }}">{{ __($p['state']) }}@if ($p['state'] === 'uploading') {{ $p['progress'] }}%@endif</span>
                                        <span class="text-xs {{ $muted }}">{{ $p['pack'] }} · {{ $p['when'] }}</span>
                                        @if (in_array($p['state'], ['failed', 'staged', 'rebooting'], true) && $p['message'])<p class="text-xs {{ $p['state'] === 'failed' ? 'text-red-600 dark:text-red-400' : $muted }} break-words max-w-xl">{{ $p['message'] }}</p>@endif
                                    @else
                                        <span class="{{ $muted }}">–</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="px-4 py-3 text-xs {{ $muted }}">
                    {{ $fw ? __('Versions come from each unit\'s status summary (every 5 minutes).') : __('Ages come from each unit\'s status summary (every 5 minutes).') }}
                    {{ __('A unit needs a DURG-FW build with the update channel (kit .56) and the privilege') }} "{{ $fw ? 'DURG-CMS: Firmware updates' : 'DURG-CMS: Signature packs' }}" {{ __('(renew its enrollment file once).') }}
                </p>
            </section>
        </div>
    </div>
</x-app-layout>
