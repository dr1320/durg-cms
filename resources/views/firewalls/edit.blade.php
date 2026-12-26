<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Edit Firewall</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">{{ $firewall->name }}</p>
            </div>
            <a href="{{ route('firewall.dashboard', $firewall) }}"
               class="inline-flex items-center text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors">
                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                Back to Dashboard
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto sm:px-6 lg:px-8">
            <form action="{{ route('firewalls.update', $firewall) }}" method="POST" enctype="multipart/form-data"
                  x-data="firewallEdit()"
                  @submit.prevent="handleSubmit($el)">
                @csrf
                @method('PUT')

                @if($errors->has('general'))
                <div class="mb-4 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400">
                    {{ $errors->first('general') }}
                </div>
                @endif

                {{-- 2-column grid on lg+, stacked on mobile --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                    {{-- ── Identity ─────────────────────────────────────── --}}
                    <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg flex flex-col">
                        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center gap-2.5">
                            <span class="flex items-center justify-center w-5 h-5 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 text-[10px] font-bold shrink-0">1</span>
                            <h3 class="text-xs font-semibold uppercase tracking-widest text-gray-400 dark:text-gray-500">Identity</h3>
                        </div>
                        <div class="px-6 py-5 flex flex-col gap-4 flex-1">

                            {{-- DURG-CMS 2.6.5: DURG-FW is the only firewall type --}}
                            <input type="hidden" name="os_type" value="durgfw">
                            <div class="flex items-center p-2.5 border rounded-lg border-amber-600 bg-amber-50/50 dark:bg-amber-950/30">
                                <img src="/images/durg-fw.svg" alt="DURG-FW" width="22" height="22" class="shrink-0 rounded">
                                <span class="ml-2 block text-xs font-semibold text-gray-900 dark:text-gray-100">DURG-FW</span>
                            </div>

                            @if(auth()->user()->isGlobalAdmin())
                                <div>
                                    <label for="company_id" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group</label>
                                    <select name="company_id" id="company_id" required
                                        class="w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                        @foreach($companies as $company)
                                            <option value="{{ $company->id }}" {{ (old('company_id', $firewall->company_id) == $company->id) ? 'selected' : '' }}>
                                                {{ $company->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('company_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                                </div>
                            @else
                                <input type="hidden" name="company_id" value="{{ $firewall->company_id }}">
                            @endif

                            <div>
                                <label for="name" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Firewall Name</label>
                                <input type="text" name="name" id="name" value="{{ old('name', $firewall->name) }}" required
                                    class="w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                            </div>

                            <div>
                                <label for="description" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    Description <span class="text-gray-400 font-normal">(optional)</span>
                                </label>
                                <textarea name="description" id="description" rows="2"
                                    class="w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm resize-y">{{ old('description', $firewall->description) }}</textarea>
                                @error('description')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                            </div>

                        </div>
                    </div>

                    {{-- ── API Connection ───────────────────────────────── --}}
                    <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg flex flex-col"
                         x-data="{ authMethod: {{ Illuminate\Support\Js::from(old('auth_method', $firewall->auth_method ?? 'basic')) }} }">
                        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center gap-2.5">
                            <span class="flex items-center justify-center w-5 h-5 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 text-[10px] font-bold shrink-0">2</span>
                            <h3 class="text-xs font-semibold uppercase tracking-widest text-gray-400 dark:text-gray-500">API Connection</h3>
                        </div>
                        <div class="px-6 py-5 flex flex-col gap-4 flex-1">

                            <div>
                                <label for="url" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Firewall URL</label>
                                <input type="url" name="url" id="url" value="{{ old('url', $firewall->url) }}" required
                                    placeholder="https://192.168.1.1"
                                    class="w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                @error('url')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                            </div>

                            @include('firewalls.partials.tls-trust')

                            <input type="hidden" name="auth_method" value="basic">

                            <div x-show="authMethod === 'basic'" class="grid grid-cols-2 gap-4" x-cloak>
                                <div>
                                    <label for="api_key" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"
                                           x-text="'API key'"></label>
                                    <input type="text" name="api_key" id="api_key"
                                        value="{{ old('api_key', '') }}"
                                        placeholder="{{ !empty($firewall->api_key) ? 'Configured (Leave blank to keep current)' : 'Enter API Key / Username' }}"
                                        class="w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                    @if(!empty($firewall->api_key))
                                        <p class="flex items-center gap-1 text-[10px] text-gray-400 dark:text-gray-500 mt-1">
                                            <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            Configured — leave blank to keep current
                                        </p>
                                    @endif
                                    @error('api_key')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="api_secret" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"
                                           x-text="'API secret'"></label>
                                    <div class="relative" x-data="{ show: false }">
                                        <input :type="show ? 'text' : 'password'" name="api_secret" id="api_secret"
                                            placeholder="Leave blank to keep current"
                                            class="w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm pr-9">
                                        <button type="button" @click="show = !show"
                                                class="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors"
                                                :title="show ? 'Hide' : 'Show'">
                                            <svg x-show="!show" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            <svg x-show="show" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                                        </button>
                                    </div>
                                    @if(!empty($firewall->api_secret))
                                        <p class="flex items-center gap-1 text-[10px] text-gray-400 dark:text-gray-500 mt-1">
                                            <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            Configured — leave blank to keep current
                                        </p>
                                    @endif
                                    @error('api_secret')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                                </div>
                            </div>


                        </div>
                    </div>


                    {{-- ── Location (2.6.5: typed in; no online address search, no map) ── --}}
                    <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg flex flex-col">
                        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center gap-2.5">
                            <h3 class="text-xs font-semibold uppercase tracking-widest text-gray-400 dark:text-gray-500">Location</h3>
                        </div>
                        <div class="px-6 py-5 flex flex-col gap-3 flex-1">
                            <label for="address" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Address / site location</label>
                            <textarea name="address" id="address" rows="3" maxlength="255" placeholder="e.g. Building, campus, city"
                                class="block w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 text-sm">{{ old('address', $firewall->address) }}</textarea>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Shown on the site status board and the firewall's site details.</p>
                            @error('address')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>

                </div>{{-- /grid --}}

                <div class="mt-6 flex items-center gap-3">
                    <button type="submit"
                            x-bind:disabled="!dirty"
                            x-bind:class="!dirty ? 'opacity-50 cursor-not-allowed' : ''"
                            x-bind:title="!dirty ? 'No changes to save' : ''"
                            class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500 focus:bg-indigo-500 active:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900 transition ease-in-out duration-150">
                        {{ __('Save Changes') }}
                    </button>
                    <a href="{{ route('firewall.dashboard', $firewall) }}">
                        <x-secondary-button>{{ __('Cancel') }}</x-secondary-button>
                    </a>
                    <span x-show="!dirty" x-cloak
                          class="flex items-center gap-1 text-xs text-gray-400 dark:text-gray-500 ml-1">
                        <svg class="w-3.5 h-3.5 text-green-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                        All changes saved
                    </span>
                </div>

                {{-- ── Credential Confirmation Modal ───────────────────── --}}
                <div x-show="modal.open"
                     x-cloak
                     class="fixed inset-0 z-50 flex items-center justify-center p-4"
                     @keydown.escape.window="cancelModal()">

                    {{-- Backdrop --}}
                    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm"
                         @click="cancelModal()"></div>

                    {{-- Panel --}}
                    <div class="relative bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-md"
                         x-show="modal.open"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                         x-transition:leave-end="opacity-0 translate-y-2 scale-95">

                        {{-- Header --}}
                        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center gap-3">
                            <div class="w-9 h-9 rounded-full bg-indigo-100 dark:bg-indigo-900/50 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100"
                                    x-text="modal.title"></h2>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Required to authorize this change</p>
                            </div>
                        </div>

                        {{-- Body --}}
                        <div class="px-6 py-5 space-y-4">

                            {{-- Explanation of what triggered the modal --}}
                            <p x-show="modal.reasons.length > 0"
                               class="text-sm text-gray-600 dark:text-gray-300"
                               x-text="'Because ' + modal.reasons.join(' and ') + ', your credentials must be re-entered to authorize this change.'">
                            </p>

                            {{-- API Password (basic auth) --}}
                            <div x-show="modal.needsApiSecret">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    API Password
                                </label>
                                <input type="password"
                                       x-ref="modalApiSecret"
                                       x-model="modal.apiSecretInput"
                                       class="w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm"
                                       placeholder="Enter your API password"
                                       @keydown.enter.prevent="confirmModal()">
                                <p class="text-xs text-gray-400 mt-1">This will be used as the API password for the updated connection.</p>
                            </div>



                        </div>

                        {{-- Footer --}}
                        <div class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 flex items-center gap-3">
                            <x-primary-button type="button" @click="confirmModal()">{{ __('Confirm & Save') }}</x-primary-button>
                            <x-secondary-button type="button" @click="cancelModal()">{{ __('Go Back') }}</x-secondary-button>
                        </div>

                    </div>
                </div>
                {{-- /modal --}}

            </form>
        </div>
    </div>

    <script>
        function firewallEdit() {
            // Original server-rendered values — used to detect what changed
            const orig = {
                url:            {{ Illuminate\Support\Js::from($firewall->url) }},
                tlsPin:         {{ Illuminate\Support\Js::from($firewall->tls_public_key_pin) }},
                authMethod:     {{ Illuminate\Support\Js::from($firewall->auth_method ?? 'basic') }},
            };

            return {
                // Shared state consumed by inner x-data scopes
                osType: 'durgfw',

                // Dirty tracking — true once any field value changes
                dirty: false,

                init() {
                    // Listen for any input or change on the form and mark dirty
                    this.$el.addEventListener('input',  () => { this.dirty = true; });
                    this.$el.addEventListener('change', () => { this.dirty = true; });
                },

                // Modal state
                modal: {
                    open:           false,
                    title:          '',
                    reasons:        [],
                    needsApiSecret: false,
                    needsToken:     false,
                    sshWarning:     false,
                    apiSecretInput: '',
                    apiTokenInput:  '',
                },

                _form: null,

                handleSubmit(form) {
                    this._form = form;

                    const url          = form.querySelector('[name=url]')?.value ?? '';
                    const authMethod   = form.querySelector('[name=auth_method]')?.value ?? 'basic';
                    const tlsPin       = form.querySelector('[name=tls_public_key_pin]')?.value ?? '';
                    const certInput    = form.querySelector('[name=tls_certificate]');
                    const certUploaded = !!(certInput?.files?.length);

                    const urlChanged    = url.replace(/\/$/, '') !== (orig.url ?? '').replace(/\/$/, '');
                    const tlsChanged    = tlsPin !== (orig.tlsPin ?? '') || certUploaded;
                    const connChanged   = urlChanged || tlsChanged;

                    // Only show modal if connection changed AND the password field is empty
                    // (if the user already typed a new password, submit normally)
                    const apiSecretVal  = form.querySelector('[name=api_secret]')?.value ?? '';
                    const apiTokenVal   = form.querySelector('[name=api_token]')?.value ?? '';
                    const needsSecret   = connChanged && authMethod === 'basic'  && !apiSecretVal;
                    const needsToken    = false;   // DURG-FW: key and secret only
                    const sshWarning    = false;   // DURG-FW: no SSH backup

                    // Nothing to intercept — submit directly
                    if (!needsSecret && !needsToken && !sshWarning) {
                        form.submit();
                        return;
                    }

                    // Build reasons list for modal explanation
                    const reasons = [];
                    if (urlChanged)  reasons.push('the Firewall URL was changed');
                    if (tlsChanged)  reasons.push('the trusted TLS certificate was updated');

                    this.modal.reasons        = reasons;
                    this.modal.needsApiSecret = needsSecret;
                    this.modal.needsToken     = needsToken;
                    this.modal.sshWarning     = sshWarning;
                    this.modal.apiSecretInput = '';
                    this.modal.apiTokenInput  = '';
                    this.modal.title = (needsSecret || needsToken)
                        ? 'API Credentials Required'
                        : 'Confirm Changes';
                    this.modal.open = true;

                    // Auto-focus the relevant password field after transition
                    this.$nextTick(() => setTimeout(() => {
                        if (needsSecret) this.$refs.modalApiSecret?.focus();
                        else if (needsToken) this.$refs.modalApiToken?.focus();
                    }, 50));
                },

                confirmModal() {
                    // Copy modal values into the actual form fields before native submit
                    if (this.modal.needsApiSecret && this._form) {
                        const el = this._form.querySelector('[name=api_secret]');
                        if (el) el.value = this.modal.apiSecretInput;
                    }
                    if (this.modal.needsToken && this._form) {
                        const el = this._form.querySelector('[name=api_token]');
                        if (el) el.value = this.modal.apiTokenInput;
                    }
                    this.modal.open = false;
                    this._form?.submit(); // native submit — bypasses @submit.prevent
                },

                cancelModal() {
                    this.modal.open = false;
                },
            };
        }
    </script>

</x-app-layout>

