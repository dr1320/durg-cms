<!DOCTYPE html>
@php
    $settings    = \App\Models\SystemSetting::pluck('value', 'key')->toArray();
    $systemTheme = $settings['theme'] ?? 'light';
    $userPref    = Auth::check() ? Auth::user()->theme_preference : null;
    // null/'default' → system setting, 'auto' → OS (SSR falls back to system),
    // 'light'/'dark' → explicit user choice
    $theme = match($userPref) {
        'light'  => 'light',
        'dark'   => 'dark',
        default  => $systemTheme, // null (default) and 'auto' both SSR as system theme
    };
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    class="{{ $theme === 'dark' ? 'dark' : '' }} h-full bg-gray-100 dark:bg-gray-900 overflow-hidden">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- FOUC prevention for OS-auto mode:
         The server renders with the system theme as a safe SSR fallback.
         This inline script runs before any stylesheet and corrects the dark
         class immediately based on the real OS preference. --}}
    @if($userPref === 'auto')
    <script>
    (function () {
        var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.classList.toggle('dark', prefersDark);
    }());
    </script>
    @endif

    <title>{{ config('app.name', 'Laravel') }}</title>

    <!-- Favicon -->
    @php
        $favicon = $settings['icon_path'] ?? ($settings['favicon_path'] ?? ($settings['logo_path'] ?? asset('favicon.ico')));
    @endphp
    <link rel="icon" href="{{ $favicon }}">

    <!-- Fonts -->

    <!-- Scripts -->
    <script>
        const protocol = window.location.protocol;
        const isSecure = protocol === 'https:';
        window.DurgConfig = {
            reverb: {
                key: "{{ env('VITE_REVERB_APP_KEY') }}",
                host: window.location.hostname,
                port: window.location.port || (isSecure ? 443 : 80),
                scheme: isSecure ? 'https' : 'http'
            }
        };
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] {
            display: none !important;
        }

        .form-input-reset {
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
            background-color: transparent !important;
        }
    </style>
    <link rel="manifest" href="{{ route('manifest') }}">
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').then(function (registration) {
                    console.log('ServiceWorker registration successful with scope: ', registration.scope);
                }, function (err) {
                    console.log('ServiceWorker registration failed: ', err);
                });
            });
        }
    </script>
</head>

<body class="font-sans antialiased h-full overflow-hidden bg-gray-100 dark:bg-gray-900 flex flex-col"
    x-data="{ sidebarOpen: false, collapsed: window.innerWidth < 1536 }"
    @resize.window="collapsed = window.innerWidth < 1536">
    <!-- Global System Update Listener -->
    @if(auth()->user()?->isGlobalAdmin())
        {{-- 2.8.0: no in-app updater (DURG-CMS is updated with a new offline bundle) --}}
    @endif

    <!-- Mobile Header -->
    <div
        class="md:hidden flex items-center justify-between h-16 bg-durg-900 border-b border-durg-800 px-4 z-40 relative">
        <a href="{{ route('dashboard') }}">
            @if(isset($settings['logo_path']))
                <img src="{{ $settings['logo_path'] }}" class="block h-8 w-auto" alt="Logo">
            @else
                <img src="{{ asset('images/logo.png') }}" class="block h-8 w-auto" alt="Logo">
            @endif
        </a>
        <button @click="sidebarOpen = !sidebarOpen" class="text-gray-400 hover:text-white focus:outline-none">
            <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
    </div>

    <div class="flex-1 flex bg-gray-100 dark:bg-gray-900 overflow-hidden">
        @include('layouts.sidebar')

        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white dark:bg-gray-800 shadow z-10">
                    <div class="max-w-full mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            @if(request()->route('firewall'))
                @include('layouts.navigation')
            @endif

            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-100 dark:bg-gray-900 pb-20">

                <!-- Page Content -->
                @isset($firewall)
                    <div class="max-w-full mx-auto px-4 sm:px-6 lg:px-8 mt-4">
                        <x-apply-changes-banner :firewall="$firewall" />
                    </div>
                @endisset


                {{ $slot }}
            </main>
        </div>
    </div>
    <script src="/vendor/sweetalert2/sweetalert2.all.min.js"></script>
    <script>
        // Set Default Options for SweetAlert2 to prevent layout shifts
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true
        });

        // Global Override to prevent body padding shift
        const swalFire = Swal.fire;
        Swal.fire = function (args) {
            // If args is an object, merge defaults
            if (typeof args === 'object' && args !== null) {
                args.heightAuto = false;
                args.scrollbarPadding = false;
            }
            return swalFire.apply(this, arguments);
        };
    </script>

    {{-- ── Global JS toast helper (replaces Swal toasts site-wide) ──────────────────────── --}}
    <script>
        /**
         * Show a toast using the same Alpine-powered design as server flash toasts.
         * @param {'success'|'error'|'warning'|'info'} type
         * @param {string} title  Bold heading
         * @param {string} msg    Body text (optional)
         * @param {number} ms     Auto-dismiss ms (default 4000; 0 = persistent)
         */
        window.showToast = function(type, title, msg, ms) {
            msg = msg || '';
            ms  = (ms === undefined) ? 4000 : ms;
            const container = document.querySelector('.fixed.top-6.right-6');
            if (!container) return;

            const C = {
                success: { ring:'bg-green-100 dark:bg-green-900/50', icon:'text-green-600 dark:text-green-400', bar:'bg-green-500', fill:true,
                    svg:'<path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>'},
                error:   { ring:'bg-red-100 dark:bg-red-900/50',   icon:'text-red-600 dark:text-red-400',   bar:'bg-red-500',   fill:false,
                    svg:'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>'},
                warning: { ring:'bg-amber-100 dark:bg-amber-900/50',icon:'text-amber-600 dark:text-amber-400',bar:'bg-amber-500',fill:false,
                    svg:'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>'},
                info:    { ring:'bg-blue-100 dark:bg-blue-900/50',  icon:'text-blue-600 dark:text-blue-400',  bar:'bg-blue-500',  fill:false,
                    svg:'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>'},
            };
            const c = C[type] || C.info;
            // DURG: title and message are text (they can carry firewall or server text)
            const _esc = s => String(s ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
            title = _esc(title); msg = _esc(msg);
            const vb = c.fill ? '0 0 20 20' : '0 0 24 24';

            const el = document.createElement('div');
            el.className = 'pointer-events-auto w-80 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 overflow-hidden';
            el.style.cssText = 'opacity:0;transform:translateX(2rem) scale(.95);transition:opacity .3s,transform .3s';
            el.innerHTML = `
                <div class="flex items-start gap-3 px-4 py-3.5">
                    <div class="w-8 h-8 rounded-full ${c.ring} flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4 ${c.icon}" fill="${c.fill?'currentColor':'none'}" stroke="${c.fill?'none':'currentColor'}" viewBox="${vb}">${c.svg}</svg>
                    </div>
                    <div class="flex-1 min-w-0 pt-0.5">
                        <p class="text-sm font-medium text-gray-900 dark:text-gray-100">${title}</p>
                        ${msg ? `<p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">${msg}</p>` : ''}
                    </div>
                    <button type="button" class="_toast-close text-gray-300 hover:text-gray-500 dark:hover:text-gray-200 transition-colors shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="h-0.5 bg-gray-100 dark:bg-gray-700"><div class="_toast-bar h-full ${c.bar} transition-all duration-100 ease-linear" style="width:100%"></div></div>`;

            container.appendChild(el);
            requestAnimationFrame(() => { el.style.opacity='1'; el.style.transform='translateX(0) scale(1)'; });

            const dismiss = () => { el.style.opacity='0'; el.style.transform='translateX(2rem) scale(.95)'; setTimeout(() => el.remove(), 300); };
            el.querySelector('._toast-close').addEventListener('click', dismiss);

            if (ms > 0) {
                const bar = el.querySelector('._toast-bar');
                let pct = 100;
                const iv = setInterval(() => {
                    pct -= (100 / (ms / 100));
                    if (bar) bar.style.width = Math.max(0, pct) + '%';
                    if (pct <= 0) { clearInterval(iv); dismiss(); }
                }, 100);
            }
        };

        window.showSuccessToast = (msg, title) => window.showToast('success', title || 'Success', msg);
        window.showErrorToast   = (msg, title) => window.showToast('error',   title || 'Error',   msg);
        window.showWarningToast = (msg, title) => window.showToast('warning', title || 'Warning', msg);
        window.showInfoToast    = (msg, title) => window.showToast('info',    title || 'Info',    msg);
    </script>

    {{-- ── Global flash toasts (top-right) ────────────────────────────── --}}
    <div class="fixed top-6 right-6 z-50 flex flex-col gap-3 items-end pointer-events-none">

        @if(session('success'))
            <div x-data="{
                     show: true, progress: 100,
                     init() {
                         const iv = setInterval(() => {
                             this.progress -= 2.5;
                             if (this.progress <= 0) { clearInterval(iv); this.show = false; }
                         }, 100);
                     }
                 }"
                 x-show="show"
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-x-8 scale-95"
                 x-transition:enter-end="opacity-100 translate-x-0 scale-100"
                 x-transition:leave="transition ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-x-0 scale-100"
                 x-transition:leave-end="opacity-0 translate-x-8 scale-95"
                 class="pointer-events-auto w-80 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 overflow-hidden">
                <div class="flex items-start gap-3 px-4 py-3.5">
                    <div class="w-8 h-8 rounded-full bg-green-100 dark:bg-green-900/50 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4 text-green-600 dark:text-green-400" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div class="flex-1 min-w-0 pt-0.5">
                        <p class="text-sm font-medium text-gray-900 dark:text-gray-100">Success!</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ session('success') }}</p>
                    </div>
                    <button type="button" @click="show = false" class="text-gray-300 hover:text-gray-500 dark:hover:text-gray-200 transition-colors shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="h-0.5 bg-gray-100 dark:bg-gray-700">
                    <div class="h-full bg-green-500 dark:bg-green-400 transition-all duration-100 ease-linear" :style="`width: ${progress}%`"></div>
                </div>
            </div>
        @endif

        @if(session('error'))
            <div x-data="{ show: true }"
                 x-show="show"
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-x-8 scale-95"
                 x-transition:enter-end="opacity-100 translate-x-0 scale-100"
                 x-transition:leave="transition ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-x-0 scale-100"
                 x-transition:leave-end="opacity-0 translate-x-8 scale-95"
                 class="pointer-events-auto w-80 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 overflow-hidden">
                <div class="flex items-start gap-3 px-4 py-3.5">
                    <div class="w-8 h-8 rounded-full bg-red-100 dark:bg-red-900/50 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </div>
                    <div class="flex-1 min-w-0 pt-0.5">
                        <p class="text-sm font-medium text-gray-900 dark:text-gray-100">Error</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ session('error') }}</p>
                    </div>
                    <button type="button" @click="show = false" class="text-gray-300 hover:text-gray-500 dark:hover:text-gray-200 transition-colors shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="h-0.5 bg-red-200 dark:bg-red-900/60"></div>
            </div>
        @endif

        @if($errors->any())
            <div x-data="{ show: true }"
                 x-show="show"
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-x-8 scale-95"
                 x-transition:enter-end="opacity-100 translate-x-0 scale-100"
                 x-transition:leave="transition ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-x-0 scale-100"
                 x-transition:leave-end="opacity-0 translate-x-8 scale-95"
                 class="pointer-events-auto w-80 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 overflow-hidden">
                <div class="flex items-start gap-3 px-4 py-3.5">
                    <div class="w-8 h-8 rounded-full bg-red-100 dark:bg-red-900/50 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                    </div>
                    <div class="flex-1 min-w-0 pt-0.5">
                        <p class="text-sm font-medium text-gray-900 dark:text-gray-100">Couldn't save</p>
                        <ul class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 space-y-0.5">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <button type="button" @click="show = false" class="text-gray-300 hover:text-gray-500 dark:hover:text-gray-200 transition-colors shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="h-0.5 bg-red-200 dark:bg-red-900/60"></div>
            </div>
        @endif

    </div>
    {{-- /toasts --}}


    <!-- System Status Widget -->
    <div id="websocket-status" style="display: none;"></div> {{-- Connector for echo.js default behavior --}}

    <!-- System Status Widget (Hidden/Legacy Hook) -->
    <div id="websocket-status" style="display: none;"></div>
    <script>
        // Minimal hook to prevent errors if anything relies on it, though sidebar polls directly.
        window.updateSystemStatus = function (s) { /* No-op or log */ };

        /**
         * Shared Filterable List Mixin
         * Provides URL-persisted filtering, search, and count functionality
         * 
         * Usage in Alpine components:
         * Alpine.data('myComponent', (items) => ({
         *     ...window.filterableMixin(items, 'my-update-event'),
         *     // Your custom properties
         *     myCustomProp: 'value',
         *     
         *     init() {
         *         this.initFilterable();
         *         // Your custom init code
         *     }
         * }))
         */
        window.filterableMixin = function (items, statusEventName = 'device-updated') {
            return {
                // Filter state (initialized from URL)
                search: new URLSearchParams(window.location.search).get('search') || '',
                statusFilter: new URLSearchParams(window.location.search).get('status') || 'all',
                customerFilter: new URLSearchParams(window.location.search).get('customer') || 'all',

                // Data
                items: items,
                itemStatuses: {},

                /**
                 * Initialize filterable functionality
                 * Call this from your component's init() method
                 */
                initFilterable() {
                    // Watch for filter changes and sync to URL
                    this.$watch('search', (val) => this.updateUrl('search', val));
                    this.$watch('statusFilter', (val) => this.updateUrl('status', val));
                    this.$watch('customerFilter', (val) => this.updateUrl('customer', val));

                    // Listen for status updates to track online/offline state
                    window.addEventListener(statusEventName, (e) => {
                        if (e.detail && e.detail.id) {
                            this.itemStatuses[e.detail.id] = { online: e.detail.online };
                        }
                    });
                },

                /**
                 * Update URL query parameters
                 */
                updateUrl(key, value) {
                    const url = new URL(window.location);
                    if (value && value !== 'all') {
                        url.searchParams.set(key, value);
                    } else {
                        url.searchParams.delete(key);
                    }
                    window.history.replaceState(null, '', url);
                },

                /**
                 * Get count of items matching current filters
                 */
                filteredCount() {
                    return this.items.filter(item => {
                        // Search filter
                        const q = this.search.toLowerCase();
                        const matchesSearch = !q || (item.searchData && item.searchData.includes(q)) || (item.staticInfo && item.staticInfo.includes(q));

                        // Status filter
                        let matchesStatus = true;
                        if (this.statusFilter !== 'all') {
                            const status = this.itemStatuses[item.id];
                            const isOnline = status ? status.online : (item.online || false);
                            if (this.statusFilter === 'online' && !isOnline) matchesStatus = false;
                            if (this.statusFilter === 'offline' && isOnline) matchesStatus = false;
                        }

                        // Customer/Group filter
                        let matchesCustomer = true;
                        if (this.customerFilter !== 'all') {
                            if (item.companyName !== this.customerFilter) matchesCustomer = false;
                        }

                        return matchesSearch && matchesStatus && matchesCustomer;
                    }).length;
                }
            };
        };

        /**
         * Column Selector Mixin
         * Provides show/hide column state for any table, persisted to localStorage.
         *
         * Usage:
         *   x-data="{
         *     ...window.columnSelectorMixin('my_table_v1', [
         *       { key: 'host',    label: 'Host',    default: true  },
         *       { key: 'address', label: 'Address', default: false },
         *     ]),
         *     // your other props...
         *     init() { this.initColumns(); }
         *   }"
         *
         * Then use x-show="cols.host" on <th> and <td> pairs.
         * Drop the <column-selector> component (column-selector.blade.php) in the toolbar.
         */
        window.columnSelectorMixin = function (storageKey, columnDefs) {
            const stored = JSON.parse(localStorage.getItem(storageKey) || 'null') || {};
            const cols = {};
            for (const def of columnDefs) {
                cols[def.key] = Object.prototype.hasOwnProperty.call(stored, def.key)
                    ? stored[def.key]
                    : (def.default !== false);
            }

            const countHidden = (c) => columnDefs.filter(d => !d.always && !c[d.key]).length;

            return {
                _columnDefs: columnDefs,
                cols,
                colSelectorOpen: false,
                hiddenColCount: countHidden(cols), // plain reactive property — safe to spread

                initColumns() {
                    // Re-compute hiddenColCount and persist whenever cols changes.
                    // We replace the whole cols object in toggleCol/resetColumns so
                    // a shallow $watch is sufficient.
                    this.$watch('cols', (val) => {
                        this.hiddenColCount = countHidden(val);
                        localStorage.setItem(storageKey, JSON.stringify(val));
                    });
                },

                toggleCol(key) {
                    const def = this._columnDefs.find(d => d.key === key);
                    if (def?.always) return;
                    this.cols = { ...this.cols, [key]: !this.cols[key] };
                },

                resetColumns() {
                    const defaults = {};
                    for (const def of this._columnDefs) defaults[def.key] = def.default !== false;
                    this.cols = defaults;
                    localStorage.removeItem(storageKey);
                },
            };
        };
    </script>
    <!-- PWA INSTALL BUTTON -->
    <div id="pwa-install-container" class="fixed bottom-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-2"
        style="display: none;">
        <button id="pwa-install-btn"
            class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-full shadow-lg flex items-center space-x-2 transition-all transform hover:scale-105">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
            </svg>
            <span>Install App</span>
        </button>
        <button id="pwa-dismiss-btn"
            class="bg-gray-800/80 hover:bg-gray-700 text-gray-200 p-2 rounded-full shadow-lg transition-all backdrop-blur-sm"
            title="Dismiss temporarily">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    <script>
        (function () {
            // ... existing PWA code ...
            window.deferredPrompt = null;
            const installContainer = document.getElementById('pwa-install-container');
            const installBtn = document.getElementById('pwa-install-btn');
            const dismissBtn = document.getElementById('pwa-dismiss-btn');

            // Global install function for sidebar/other components
            window.pwaInstall = function () {
                if (window.deferredPrompt) {
                    window.deferredPrompt.prompt();
                    window.deferredPrompt.userChoice.then((choiceResult) => {
                        window.deferredPrompt = null;
                        if (choiceResult.outcome === 'accepted') {
                            console.log('PWA: User accepted the A2HS prompt');
                            installContainer.style.display = 'none';
                        } else {
                            console.log('PWA: User dismissed the A2HS prompt');
                        }
                    });
                } else {
                    console.log('PWA: No deferred prompt available');
                }
            };

            window.addEventListener('beforeinstallprompt', (e) => {
                // Prevent Chrome 67 and earlier from automatically showing the prompt
                e.preventDefault();
                // Stash the event so it can be triggered later.
                window.deferredPrompt = e;

                // Dispatch event for other components (like sidebar) to know install is available
                window.dispatchEvent(new CustomEvent('pwa-ready'));

                // Show floating button only if not dismissed in this session
                if (!sessionStorage.getItem('pwa-dismissed')) {
                    installContainer.style.display = 'flex'; // Changed to flex for button alignment
                    console.log('PWA: Install event captured, button shown');
                } else {
                    console.log('PWA: Install event captured, but button dismissed for session');
                }
            });

            installBtn.addEventListener('click', (e) => {
                window.pwaInstall();
            });

            dismissBtn.addEventListener('click', (e) => {
                installContainer.style.display = 'none';
                sessionStorage.setItem('pwa-dismissed', 'true');
                console.log('PWA: Floating button dismissed for session');
            });

            window.addEventListener('appinstalled', () => {
                window.deferredPrompt = null;
                installContainer.style.display = 'none';
                console.log('PWA: App installed');
                // Optional: dispatch event to update sidebar state
                window.dispatchEvent(new CustomEvent('pwa-installed'));
            });
        })();
    </script>

    {{-- DURG-CMS 3.0.0: details panel for alerts, events and log lines on every page --}}
    @auth <x-durg-details /> @endauth
</body>

</html>