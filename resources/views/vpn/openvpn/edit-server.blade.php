<x-app-layout>
    <x-slot name="header">
        <x-firewall-header title="{{ $id ? __('Edit OpenVPN Server') : __('Add OpenVPN Server') }}" :firewall="$firewall" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-full mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    @if (session('error'))
                        <div class="alert alert-danger mb-4" role="alert">
                            {{ session('error') }}
                        </div>
                    @endif

                    <form method="POST"
                        action="{{ $id ? route('vpn.openvpn.server.update', [$firewall, $id]) : route('vpn.openvpn.server.store', $firewall) }}"
                        x-data="{ activeTab: 'general' }">
                        @csrf
                        @if($id)
                            @method('PUT')
                        @endif

                        @php
                            // after a refused save the entered values come back; an unticked box is then absent from the input
                            $again = session()->hasOldInput();
                            $current = fn ($name, $f) => $again ? old($name, in_array($f['type'], ['multi', 'list']) ? [] : '') : $f['value'];
                        @endphp

                        <div class="border-b border-gray-200 dark:border-gray-700 mb-6">
                            <nav class="-mb-px flex space-x-8 overflow-x-auto">
                                @foreach (\App\Support\OpenVpnServerForm::TABS as $tab => $title)
                                    <button type="button" @click="activeTab = '{{ $tab }}'"
                                        :class="activeTab === '{{ $tab }}' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 hover:border-gray-300'"
                                        class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">{{ $title }}</button>
                                @endforeach
                            </nav>
                        </div>

                        @foreach (\App\Support\OpenVpnServerForm::TABS as $tab => $title)
                            <div x-show="activeTab === '{{ $tab }}'" class="space-y-6" @if (!$loop->first) style="display: none;" @endif>
                                @foreach ($fields as $name => $f)
                                    @continue($f['tab'] !== $tab)
                                    @php($value = $current($name, $f))
                                    @if ($f['type'] === 'bool')
                                        <div class="flex items-center">
                                            <input type="checkbox" class="pf-checkbox" id="{{ $name }}" name="{{ $name }}" value="1" @checked($value === '1')>
                                            <label for="{{ $name }}" class="ml-2 text-sm text-gray-700 dark:text-gray-300">{{ $f['label'] }}</label>
                                        </div>
                                    @else
                                        <div>
                                            <label for="{{ $name }}" class="pf-label">{{ $f['label'] }}</label>
                                            @if ($f['type'] === 'select')
                                                <select class="pf-input" id="{{ $name }}" name="{{ $name }}">
                                                    @foreach ($f['options'] as $key => $text)
                                                        <option value="{{ $key }}" @selected((string) $key === (string) $value)>{{ $text }}</option>
                                                    @endforeach
                                                </select>
                                            @elseif ($f['type'] === 'multi')
                                                <select class="pf-input" id="{{ $name }}" name="{{ $name }}[]" multiple size="{{ min(8, max(2, count($f['options']))) }}">
                                                    @foreach ($f['options'] as $key => $text)
                                                        <option value="{{ $key }}" @selected(in_array((string) $key, (array) $value, true))>{{ $text }}</option>
                                                    @endforeach
                                                </select>
                                            @elseif ($f['type'] === 'list')
                                                <textarea class="pf-input" id="{{ $name }}" name="{{ $name }}" rows="3">{{ is_array($value) ? implode("\n", $value) : $value }}</textarea>
                                            @else
                                                <input type="{{ $f['type'] === 'number' ? 'number' : 'text' }}" @if ($f['type'] === 'number') min="0" @endif class="pf-input" id="{{ $name }}" name="{{ $name }}" value="{{ $value }}">
                                            @endif
                                            @if ($f['type'] === 'list' || $f['type'] === 'multi' || $f['help'] !== '')
                                                <p class="pf-help-text mt-1">{{ trim($f['help'] . ($f['type'] === 'list' ? ' One per line.' : ($f['type'] === 'multi' ? ' Hold Ctrl/Cmd to select several or none.' : ''))) }}</p>
                                            @endif
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        @endforeach

                        <div class="mt-8 pt-6 border-t border-gray-200 dark:border-gray-700 flex items-center justify-between gap-4">
                            <p class="pf-help-text">
                                {{ $id ? 'Saving a change restarts this VPN server: connected users are disconnected and reconnect. Settings not shown here stay as they are on the firewall.' : 'The new VPN server starts as soon as it is saved, if it is enabled.' }}
                            </p>
                            <button type="submit" class="pf-btn pf-btn-primary whitespace-nowrap">Save Server</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
