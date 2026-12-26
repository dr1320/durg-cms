<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('System Settings') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-full mx-auto sm:px-6 lg:px-8 space-y-6">

            <form method="POST" action="{{ route('system.settings.update') }}" enctype="multipart/form-data" x-data="{ 
                      activeTab: 'configuration',
                      sidebarBg: '{{ $settings['sidebar_bg'] ?? '#0B2D5B' }}', 
                      sidebarText: '{{ $settings['sidebar_text'] ?? '#D6E0F0' }}',
                      recommendedText() {
                        const r = parseInt(this.sidebarBg.substr(1,2),16);
                        const g = parseInt(this.sidebarBg.substr(3,2),16);
                        const b = parseInt(this.sidebarBg.substr(5,2),16);
                        const yiq = ((r*299)+(g*587)+(b*114))/1000;
                        return (yiq >= 128) ? '#1f2937' : '#ffffff';
                      }
                  }">
                @csrf
                @method('POST')

                <!-- Tabs Navigation -->
                <div class="border-b border-gray-200 dark:border-gray-700 mb-6">
                    <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                        <button type="button" @click="activeTab = 'configuration'"
                            :class="activeTab === 'configuration' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'"
                            class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm transition-colors duration-150">
                            System Configuration
                        </button>

                        <button type="button" @click="activeTab = 'maintenance'"
                            :class="activeTab === 'maintenance' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'"
                            class="whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm transition-colors duration-150">
                            Maintenance & Operations
                        </button>
                    </nav>
                </div>

                <!-- Maintenance Tab Content -->
                <div x-show="activeTab === 'maintenance'" x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0 translate-y-2"
                    x-transition:enter-end="opacity-100 translate-y-0" style="display: none;">

                    {{-- 2.8.0: no in-app updater; DURG-CMS is updated with a new offline bundle (install.sh --upgrade) --}}

                    {{-- 3.2: the Performance Tuning card is removed (EAL4 gap G-CMS-4): it read bare-metal supervisor and
                         PHP-FPM files that do not exist in the container deployment. Workers: DURG_WORKERS in .env. --}}

                    <!-- Section: System Backups -->

                    <div class="card-modern">
                        <div class="card-header-modern">
                            <div class="card-icon-wrapper">
                                <svg class="card-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="card-title-modern">System Backups</h3>
                                <p class="card-subtitle-modern">Manage system configuration backups and restoration.</p>
                            </div>
                        </div>
                        <div class="card-body-modern">
                            <div class="flex items-center justify-between">
                                <div class="text-sm text-gray-500 dark:text-gray-400">
                                    Create encrypted backups of your system configuration, tenants, and users.
                                </div>
                                <a href="{{ route('system.backups.index') }}"
                                    class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                    Manage Backups &rarr;
                                </a>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Configuration Tab Content -->
                <div x-show="activeTab === 'configuration'" x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0 translate-y-2"
                    x-transition:enter-end="opacity-100 translate-y-0">

                    <!-- Section: Dashboard Defaults -->
                    <div class="card-modern mb-6">
                        <div class="card-header-modern">
                            <div class="card-icon-wrapper">
                                <svg class="card-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="card-title-modern">Dashboard Defaults</h3>
                                <p class="card-subtitle-modern">Set the default firewall grid layout for new users or devices that haven't chosen a preference yet. Individual users can always override this locally.</p>
                            </div>
                        </div>
                        <div class="card-body-modern">
                            <div class="space-y-3">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">Default Dashboard Layout</label>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" x-data="{ layout: '{{ $settings['dashboard_default_layout'] ?? 'cards' }}' }">
                                    {{-- Cards option --}}
                                    <label class="relative flex cursor-pointer rounded-xl border-2 p-4 transition-all duration-150"
                                        :class="layout === 'cards' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/20' : 'border-gray-200 dark:border-gray-700 hover:border-indigo-300 dark:hover:border-indigo-600 bg-white dark:bg-gray-800'">
                                        <input type="radio" name="dashboard_default_layout" value="cards"
                                            class="sr-only" @change="layout = 'cards'"
                                            {{ ($settings['dashboard_default_layout'] ?? 'cards') === 'cards' ? 'checked' : '' }}>
                                        <div class="flex items-start gap-3 w-full">
                                            <div class="shrink-0 mt-0.5">
                                                <svg class="w-5 h-5 transition-colors" :class="layout === 'cards' ? 'text-indigo-600 dark:text-indigo-400' : 'text-gray-400'"
                                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>
                                                </svg>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold transition-colors" :class="layout === 'cards' ? 'text-indigo-700 dark:text-indigo-300' : 'text-gray-900 dark:text-gray-100'">Cards</p>
                                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Full detail view with metrics, graphs, and system info. Best for ≤ 20 firewalls.</p>
                                            </div>
                                        </div>
                                    </label>

                                    {{-- Compact option --}}
                                    <label class="relative flex cursor-pointer rounded-xl border-2 p-4 transition-all duration-150"
                                        :class="layout === 'compact' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/20' : 'border-gray-200 dark:border-gray-700 hover:border-indigo-300 dark:hover:border-indigo-600 bg-white dark:bg-gray-800'">
                                        <input type="radio" name="dashboard_default_layout" value="compact"
                                            class="sr-only" @change="layout = 'compact'"
                                            {{ ($settings['dashboard_default_layout'] ?? 'cards') === 'compact' ? 'checked' : '' }}>
                                        <div class="flex items-start gap-3 w-full">
                                            <div class="shrink-0 mt-0.5">
                                                <svg class="w-5 h-5 transition-colors" :class="layout === 'compact' ? 'text-indigo-600 dark:text-indigo-400' : 'text-gray-400'"
                                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <rect x="3" y="3" width="4" height="4" rx="0.5"/><rect x="10" y="3" width="4" height="4" rx="0.5"/><rect x="17" y="3" width="4" height="4" rx="0.5"/><rect x="3" y="10" width="4" height="4" rx="0.5"/><rect x="10" y="10" width="4" height="4" rx="0.5"/><rect x="17" y="10" width="4" height="4" rx="0.5"/><rect x="3" y="17" width="4" height="4" rx="0.5"/><rect x="10" y="17" width="4" height="4" rx="0.5"/><rect x="17" y="17" width="4" height="4" rx="0.5"/>
                                                </svg>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold transition-colors" :class="layout === 'compact' ? 'text-indigo-700 dark:text-indigo-300' : 'text-gray-900 dark:text-gray-100'">Compact</p>
                                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Dense 3–4 column grid with key metrics only. Ideal for 20–200 firewalls.</p>
                                            </div>
                                        </div>
                                    </label>

                                    {{-- List option --}}
                                    <label class="relative flex cursor-pointer rounded-xl border-2 p-4 transition-all duration-150"
                                        :class="layout === 'list' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/20' : 'border-gray-200 dark:border-gray-700 hover:border-indigo-300 dark:hover:border-indigo-600 bg-white dark:bg-gray-800'">
                                        <input type="radio" name="dashboard_default_layout" value="list"
                                            class="sr-only" @change="layout = 'list'"
                                            {{ ($settings['dashboard_default_layout'] ?? 'cards') === 'list' ? 'checked' : '' }}>
                                        <div class="flex items-start gap-3 w-full">
                                            <div class="shrink-0 mt-0.5">
                                                <svg class="w-5 h-5 transition-colors" :class="layout === 'list' ? 'text-indigo-600 dark:text-indigo-400' : 'text-gray-400'"
                                                     fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
                                                </svg>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold transition-colors" :class="layout === 'list' ? 'text-indigo-700 dark:text-indigo-300' : 'text-gray-900 dark:text-gray-100'">List</p>
                                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Single row per firewall — maximum density. Best for 200+ firewalls.</p>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                                <p class="text-xs text-gray-400 dark:text-gray-500 mt-2">
                                    Users who have already selected their own layout preference will not be affected by this setting.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Section 1: Branding & Identity -->
                    <div class="card-modern">
                        <div class="card-header-modern">
                            <div class="card-icon-wrapper">
                                <svg class="card-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="card-title-modern">Branding & Identity</h3>
                                <p class="card-subtitle-modern">Customize the look and feel of your application.</p>
                            </div>
                        </div>
                        <div class="card-body-modern grid grid-cols-1 md:grid-cols-2 gap-6 space-y-0">

                            <!-- Logo Upload -->
                            <div class="col-span-1">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Custom
                                    Logo
                                    (Top Left)</label>
                                <div
                                    class="flex items-center gap-4 p-4 border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-700/50">
                                    @if(isset($settings['logo_path']))
                                        <div class="shrink-0 relative group">
                                            <img src="{{ $settings['logo_path'] }}" alt="Logo"
                                                class="h-12 w-auto object-contain p-1 rounded bg-gray-200 dark:bg-gray-700"
                                                :style="'background-color: ' + sidebarBg">
                                            <button type="button" onclick="restoreDefault('logo')"
                                                class="absolute -top-2 -right-2 bg-red-100 text-red-600 rounded-full p-1 shadow-sm opacity-0 group-hover:opacity-100 transition-opacity"
                                                title="Restore Default">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M6 18L18 6M6 6l12 12"></path>
                                                </svg>
                                            </button>
                                        </div>
                                    @else
                                        <div
                                            class="h-12 w-12 bg-gray-200 dark:bg-gray-600 rounded flex items-center justify-center text-gray-400">
                                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                </path>
                                            </svg>
                                        </div>
                                    @endif
                                    <div class="flex-1" x-data="{ fileName: null }">
                                        <input type="file" name="logo" id="logo" class="hidden" x-ref="logoInput"
                                            accept="image/*"
                                            @change="fileName = $refs.logoInput.files[0] ? $refs.logoInput.files[0].name : null">
                                        <button type="button" @click="$refs.logoInput.click()"
                                            class="inline-flex items-center px-3 py-2 border border-gray-300 dark:border-gray-600 shadow-sm text-sm leading-4 font-medium rounded-md text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                            Change Logo
                                        </button>
                                        <p x-show="fileName" x-text="fileName"
                                            class="mt-1 text-xs text-indigo-600 dark:text-indigo-400 truncate"></p>
                                        <p x-show="!fileName" class="mt-1 text-xs text-gray-500">PNG, JPG, SVG up to 2MB
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- Favicon Upload -->
                            <div class="col-span-1">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Custom
                                    Favicon</label>
                                <div
                                    class="flex items-center gap-4 p-4 border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-700/50">
                                    @if(isset($settings['favicon_path']))
                                        <div class="shrink-0 relative group">
                                            <img src="{{ $settings['favicon_path'] }}" alt="Favicon"
                                                class="h-10 w-10 object-contain p-1 rounded bg-white border border-gray-200">
                                            <button type="button" onclick="restoreDefault('favicon')"
                                                class="absolute -top-2 -right-2 bg-red-100 text-red-600 rounded-full p-1 shadow-sm opacity-0 group-hover:opacity-100 transition-opacity"
                                                title="Restore Default">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M6 18L18 6M6 6l12 12"></path>
                                                </svg>
                                            </button>
                                        </div>
                                    @else
                                        <div
                                            class="h-10 w-10 bg-gray-200 dark:bg-gray-600 rounded-full flex items-center justify-center text-gray-400">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1">
                                                </path>
                                            </svg>
                                        </div>
                                    @endif
                                    <div class="flex-1" x-data="{ fileName: null }">
                                        <input type="file" name="favicon" id="favicon" class="hidden" x-ref="favInput"
                                            accept=".ico,.png"
                                            @change="fileName = $refs.favInput.files[0] ? $refs.favInput.files[0].name : null">
                                        <button type="button" @click="$refs.favInput.click()"
                                            class="inline-flex items-center px-3 py-2 border border-gray-300 dark:border-gray-600 shadow-sm text-sm leading-4 font-medium rounded-md text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                            Change Favicon
                                        </button>
                                        <p x-show="fileName" x-text="fileName"
                                            class="mt-1 text-xs text-indigo-600 dark:text-indigo-400 truncate"></p>
                                        <p x-show="!fileName" class="mt-1 text-xs text-gray-500">ICO, PNG up to 1MB</p>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Section 2: Interface Customization -->
                    <!-- Section 2: Interface Customization -->
                    <div class="card-modern">
                        <div class="card-header-modern">
                            <div class="card-icon-wrapper">
                                <svg class="card-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="card-title-modern">Interface Customization</h3>
                                <p class="card-subtitle-modern">Manage themes and white-labeling colors.</p>
                            </div>
                        </div>
                        <div class="card-body-modern">

                            <!-- Theme Selection -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-4">System
                                    Theme</label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 max-w-md">
                                    <!-- Light Mode -->
                                    <label class="relative cursor-pointer group">
                                        <input type="radio" name="theme" value="light" class="peer sr-only" {{ ($settings['theme'] ?? 'light') === 'light' ? 'checked' : '' }}>
                                        <div
                                            class="p-4 rounded-lg border-2 border-gray-200 dark:border-gray-700 bg-white hover:border-indigo-300 peer-checked:border-indigo-600 peer-checked:bg-indigo-50 transition-all peer-checked:[&_.radio-circle]:bg-indigo-600 peer-checked:[&_.radio-circle]:border-indigo-600 peer-checked:[&_.radio-dot]:opacity-100">
                                            <div class="flex items-center justify-between">
                                                <div class="flex items-center gap-3">
                                                    <div class="p-2 rounded-full bg-gray-100 text-yellow-500">
                                                        <svg class="w-6 h-6" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                    <span class="font-medium text-gray-900">Light Mode</span>
                                                </div>
                                                <!-- Radio Circle -->
                                                <div
                                                    class="radio-circle w-5 h-5 rounded-full border border-gray-300 bg-white flex items-center justify-center transition-all">
                                                    <div
                                                        class="radio-dot w-2 h-2 rounded-full bg-white opacity-0 transition-opacity">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </label>
                                    <!-- Dark Mode -->
                                    <label class="relative cursor-pointer group">
                                        <input type="radio" name="theme" value="dark" class="peer sr-only" {{ ($settings['theme'] ?? 'light') === 'dark' ? 'checked' : '' }}>
                                        <div
                                            class="p-4 rounded-lg border-2 border-gray-200 dark:border-gray-700 bg-gray-800 hover:border-indigo-300 peer-checked:border-indigo-600 peer-checked:bg-gray-800 transition-all peer-checked:[&_.radio-circle]:bg-indigo-600 peer-checked:[&_.radio-circle]:border-indigo-600 peer-checked:[&_.radio-dot]:opacity-100">
                                            <div class="flex items-center justify-between">
                                                <div class="flex items-center gap-3">
                                                    <div class="p-2 rounded-full bg-gray-700 text-blue-300">
                                                        <svg class="w-6 h-6" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                    <span class="font-medium text-white">Dark Mode</span>
                                                </div>
                                                <!-- Radio Circle -->
                                                <div
                                                    class="radio-circle w-5 h-5 rounded-full border border-gray-300 bg-white flex items-center justify-center transition-all">
                                                    <div
                                                        class="radio-dot w-2 h-2 rounded-full bg-white opacity-0 transition-opacity">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- Sidebar Customization -->
                            <div class="pt-6 border-t border-gray-200 dark:border-gray-700">
                                <h4 class="text-base font-medium text-gray-900 dark:text-gray-100 mb-4">Sidebar
                                    Appearance
                                    (White Labeling)</h4>

                                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                                    <div class="space-y-4">
                                        <label
                                            class="block text-sm font-medium text-gray-700 dark:text-gray-300">Background
                                            Color</label>
                                        <div class="flex items-center gap-3">
                                            <input type="color" x-model="sidebarBg" name="sidebar_bg"
                                                class="h-10 w-16 p-0 border-0 rounded cursor-pointer shadow-sm shrink-0">
                                            <input type="text" x-model="sidebarBg"
                                                class="uppercase flex-1 rounded-md border-gray-300 shadow-sm sm:text-sm focus:border-indigo-500 focus:ring-indigo-500 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                        </div>
                                    </div>
                                    <div class="space-y-4">
                                        <label for="sidebar_text"
                                            class="block text-sm font-medium text-gray-700 dark:text-gray-300">Text
                                            Color</label>
                                        <div class="flex items-center gap-3">
                                            <!-- Color Swatch -->
                                            <input type="color" x-model="sidebarText" name="sidebar_text"
                                                id="sidebar_text"
                                                class="h-10 w-16 p-0 border-0 rounded cursor-pointer shadow-sm shrink-0">

                                            <!-- Hex Input -->
                                            <input type="text" x-model="sidebarText"
                                                class="uppercase flex-1 block w-full rounded-md border-gray-300 shadow-sm sm:text-sm focus:border-indigo-500 focus:ring-indigo-500 dark:bg-gray-700 dark:border-gray-600 dark:text-white">

                                            <!-- Auto-Detect Button -->
                                            <button type="button" @click="sidebarText = recommendedText()"
                                                class="shrink-0 inline-flex items-center gap-1.5 px-3 py-2 border border-gray-300 dark:border-gray-600 shadow-sm text-sm font-medium rounded-md text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500"
                                                title="Auto-detect best contrast color">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                                                    fill="currentColor" class="w-4 h-4 text-indigo-500">
                                                    <path
                                                        d="M15.98 1.804a1 1 0 00-1.96 0l-.24 1.192a1 1 0 01-.784.785l-1.192.238a1 1 0 000 1.96l1.192.238a1 1 0 01.785.785l.238 1.192a1 1 0 001.96 0l.238-1.192a1 1 0 01.785-.785l1.192-.238a1 1 0 000-1.96l-1.192-.238a1 1 0 01-.785-.785l-.238-1.192zM6.949 5.684a1 1 0 00-1.898 0l-.683 2.051a1 1 0 01-.633.633l-2.051.683a1 1 0 000 1.898l2.051.683a1 1 0 01.633.633l.683 2.051a1 1 0 001.898 0l.683-2.051a1 1 0 01.633-.633l2.051-.683a1 1 0 000-1.898l-2.051-.683a1 1 0 01-.633-.633L6.95 5.684zM13.949 13.684a1 1 0 00-1.898 0l-.184.551a1 1 0 01-.632.633l-.551.183a1 1 0 000 1.898l.551.183a1 1 0 01.633.633l.183.551a1 1 0 001.898 0l.184-.551a1 1 0 01.632-.633l.551-.183a1 1 0 000-1.898l-.551-.184a1 1 0 01-.633-.632l-.183-.551z" />
                                                </svg>
                                                <span class="hidden xl:inline">Auto</span>
                                            </button>
                                        </div>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Click Auto to pick the
                                            best
                                            text color for contrast.</p>
                                    </div>

                                    <!-- Live Preview -->
                                    <div class="lg:col-span-1">
                                        <div class="flex justify-between items-center mb-2">
                                            <label
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-300">Live
                                                Preview</label>
                                            <button type="button"
                                                @click="sidebarBg = '#0B2D5B'; sidebarText = '#D6E0F0'"
                                                class="text-xs font-medium text-indigo-600 hover:text-indigo-500 hover:underline dark:text-indigo-400 dark:hover:text-indigo-300">
                                                Reset to Default
                                            </button>
                                        </div>
                                        <div class="h-24 w-full rounded-lg shadow-inner flex flex-col justify-center px-4 transition-colors duration-200 border border-gray-200 dark:border-gray-700"
                                            :style="'background-color: ' + sidebarBg">
                                            <div class="flex items-center gap-2 mb-2" :style="'color: ' + sidebarText">
                                                <div class="w-2 h-2 rounded-full"
                                                    :style="'background-color: ' + sidebarText">
                                                </div>
                                                <span class="text-sm font-medium opacity-100">Dashboard</span>
                                            </div>
                                            <div class="flex items-center gap-2" :style="'color: ' + sidebarText">
                                                <div class="w-2 h-2 rounded-full opacity-50"
                                                    :style="'background-color: ' + sidebarText"></div>
                                                <span class="text-sm font-medium opacity-75">Firewalls</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Section: Site Configuration -->
                    <!-- Section: Site Configuration -->
                    <div class="card-modern">
                        {{-- DURG-CMS 2.7.0: the address and the web certificate are set on the host (durgctl url / durgctl cert) --}}
                        @php
                            $durgCertPem = @file_get_contents('/etc/durg/tls/cert.pem');
                            $durgCert = $durgCertPem ? @openssl_x509_parse($durgCertPem) : null;
                            $durgCertEnd = $durgCert ? \Illuminate\Support\Carbon::createFromTimestamp($durgCert['validTo_time_t']) : null;
                            $durgCertFp = $durgCertPem ? strtoupper(implode(':', str_split((string) openssl_x509_fingerprint($durgCertPem, 'sha256'), 2))) : null;
                        @endphp
                        <div class="card-header-modern">
                            <div>
                                <h3 class="card-title-modern">Address and web certificate</h3>
                                <p class="card-subtitle-modern">Set on the DURG-CMS host, not here.</p>
                            </div>
                        </div>
                        <div class="card-body-modern">
                            <dl class="grid grid-cols-3 gap-x-3 gap-y-2 text-sm">
                                <dt class="text-gray-500 dark:text-gray-400">Address</dt>
                                <dd class="col-span-2 font-mono">{{ config('app.url') }}</dd>
                                <dt class="text-gray-500 dark:text-gray-400">Certificate</dt>
                                <dd class="col-span-2">{{ $durgCert ? ($durgCert['subject']['CN'] ?? '-') : 'not readable' }}
                                    @if ($durgCertEnd)
                                        &middot; valid until {{ $durgCertEnd->format('Y-m-d') }}
                                        @if ($durgCertEnd->lt(now()->addDays(60)))<span class="text-red-600 font-semibold">(renew: durgctl cert --renew)</span>@endif
                                    @endif
                                </dd>
                                @if ($durgCertFp)
                                    <dt class="text-gray-500 dark:text-gray-400">SHA-256</dt>
                                    <dd class="col-span-2 font-mono text-xs break-all">{{ $durgCertFp }}</dd>
                                @endif
                            </dl>
                            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                                On the host: <code>sudo durgctl url https://&lt;address&gt;</code> changes the address,
                                <code>sudo durgctl cert --renew</code> makes a new self-signed certificate,
                                <code>sudo durgctl cert --import cert.pem key.pem</code> uses one issued by your organisation.
                            </p>
                        </div>
                    </div>

                    <!-- Section: Email Configuration -->
                    <div class="card-modern">
                        <div class="card-header-modern">
                            <div class="card-icon-wrapper">
                                <svg class="card-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="card-title-modern">Email Configuration</h3>
                                <p class="card-subtitle-modern">Configure email delivery settings for notifications and
                                    magic logins.</p>
                            </div>
                        </div>
                        <div class="card-body-modern space-y-6"
                            x-data="{ driver: '{{ ($settings['mail_driver'] ?? 'log') === 'smtp' ? 'smtp' : 'log' }}', port: '{{ $settings['smtp_port'] ?? '587' }}', enc: '{{ in_array($settings['smtp_encryption'] ?? '', ['tls', 'starttls', 'none'], true) ? $settings['smtp_encryption'] : 'starttls' }}',
                                setEnc(e) { const d = { tls: '465', starttls: '587', none: '25' }; if (Object.values(d).includes(this.port) || this.port === '') { this.port = d[e]; } this.enc = e; } }">

                            <!-- 3.1: generic SMTP (any server or relay); no cloud mail API providers -->
                            <div>
                                <label for="mail_driver" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Email delivery</label>
                                <select id="mail_driver" name="mail_driver" x-model="driver" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                    <option value="log">Off (mail is only written to the log)</option>
                                    <option value="smtp">Send through a mail server</option>
                                </select>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Any SMTP server or relay of your organisation. With TLS the server certificate is always checked.</p>
                            </div>

                            <div x-show="driver === 'smtp'" class="space-y-4 pt-4 border-t border-gray-200 dark:border-gray-700">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label for="smtp_host" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Server name</label>
                                        <input id="smtp_host" type="text" name="smtp_host" value="{{ $settings['smtp_host'] ?? '' }}" placeholder="smtp.example.org" autocomplete="off" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label for="smtp_port" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Port</label>
                                            <input id="smtp_port" type="number" name="smtp_port" x-model="port" min="1" max="65535" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                        </div>
                                        <div>
                                            <label for="smtp_encryption" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Security</label>
                                            <select id="smtp_encryption" name="smtp_encryption" :value="enc" @change="setEnc($event.target.value)" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                                <option value="tls" :selected="enc === 'tls'">TLS (implicit, usually 465)</option>
                                                <option value="starttls" :selected="enc === 'starttls'">STARTTLS, required (usually 587)</option>
                                                <option value="none" :selected="enc === 'none'">None - plain SMTP (usually 25)</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="smtp_username" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Login</label>
                                        <input id="smtp_username" type="text" name="smtp_username" value="{{ $settings['smtp_username'] ?? '' }}" autocomplete="off" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                    </div>
                                    <div>
                                        <label for="smtp_password" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Password</label>
                                        <input id="smtp_password" type="password" name="smtp_password" value="" autocomplete="new-password"
                                            placeholder="{{ !empty($settings['smtp_password_set']) ? 'stored - type to replace' : '' }}" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Stored encrypted and never shown again.</p>
                                    </div>
                                    <div class="col-span-1 md:col-span-2">
                                        <label for="smtp_ca_pem" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Trusted CA certificate (optional, PEM)</label>
                                        <textarea id="smtp_ca_pem" name="smtp_ca_pem" rows="3" placeholder="-----BEGIN CERTIFICATE-----" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white font-mono text-xs">{{ $settings['smtp_ca_pem'] ?? '' }}</textarea>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Only for a mail server with a certificate from an internal CA.</p>
                                    </div>
                                    <div class="col-span-1 md:col-span-2" x-show="enc === 'none'" x-cloak>
                                        <p class="p-2 rounded-md text-sm bg-orange-50 text-orange-800 dark:bg-orange-900/40 dark:text-orange-200 border border-orange-200 dark:border-orange-800">
                                            Without TLS, mail and the login are sent in clear text. Use this only for a relay inside a protected network.</p>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <!-- From Address -->
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">From
                                            Address</label>
                                        <input type="email" name="mail_from_address"
                                            value="{{ $settings['mail_from_address'] ?? 'hello@example.com' }}"
                                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                    </div>

                                    <!-- From Name -->
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">From
                                            Name</label>
                                        <input type="text" name="mail_from_name"
                                            value="{{ $settings['mail_from_name'] ?? config('app.name') }}"
                                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                    </div>
                                </div>

                                <!-- 3.1: alert mails -->
                                <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700 space-y-4">
                                    <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Alert mails</h4>
                                    <input type="hidden" name="alert_mail_enabled" value="0">
                                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300"><input type="checkbox" name="alert_mail_enabled" value="1" {{ ($settings['alert_mail_enabled'] ?? '0') === '1' ? 'checked' : '' }}> Send alert mails</label>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                        <div><label for="alert_mail_to_critical" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Critical - at once (also in quiet hours)</label>
                                            <input id="alert_mail_to_critical" type="text" name="alert_mail_to_critical" value="{{ $settings['alert_mail_to_critical'] ?? '' }}" placeholder="soc@example.gov.in" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white"></div>
                                        <div><label for="alert_mail_to_high" class="block text-sm font-medium text-gray-700 dark:text-gray-300">High - grouped, every 5 minutes</label>
                                            <input id="alert_mail_to_high" type="text" name="alert_mail_to_high" value="{{ $settings['alert_mail_to_high'] ?? '' }}" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white"></div>
                                        <div><label for="alert_mail_to_warning" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Warning - daily summary at 08:00</label>
                                            <input id="alert_mail_to_warning" type="text" name="alert_mail_to_warning" value="{{ $settings['alert_mail_to_warning'] ?? '' }}" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white"></div>
                                    </div>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">Several addresses: separate with commas. An alert is mailed once; it is not mailed again while it stays open.</p>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                        <div><label for="alert_mail_quiet" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Quiet hours for high alerts</label>
                                            <input id="alert_mail_quiet" type="text" name="alert_mail_quiet" value="{{ $settings['alert_mail_quiet'] ?? '22:00-07:00' }}" placeholder="22:00-07:00" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white"></div>
                                        <div><label for="alert_mail_language" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Language</label>
                                            <select id="alert_mail_language" name="alert_mail_language" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                                @foreach (['en' => 'English', 'hi' => 'हिन्दी (Hindi)', 'both' => 'Both'] as $k => $v)
                                                    <option value="{{ $k }}" {{ ($settings['alert_mail_language'] ?? 'en') === $k ? 'selected' : '' }}>{{ $v }}</option>
                                                @endforeach
                                            </select></div>
                                        <div class="flex items-end"><input type="hidden" name="alert_mail_resolved" value="0">
                                            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300"><input type="checkbox" name="alert_mail_resolved" value="1" {{ ($settings['alert_mail_resolved'] ?? '0') === '1' ? 'checked' : '' }}> Mail again when alerts are resolved</label></div>
                                    </div>
                                </div>

                                <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700"
                                    x-data="emailTester()">
                                    <h4 class="text-sm font-medium text-gray-900 dark:text-white mb-4">Test
                                        Configuration
                                    </h4>
                                    <div class="flex gap-4 items-end">
                                        <div class="flex-1">
                                            <label
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-300">Send
                                                Test Email To</label>
                                            <input type="email" x-model="testEmail" placeholder="your@email.com"
                                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                        </div>
                                        <button type="button" @click="sendTestEmail" :disabled="loading"
                                            class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-50">
                                            <span x-show="!loading">Send Test Email</span>
                                            <span x-show="loading">Sending...</span>
                                        </button>
                                    </div>
                                    <!-- Feedback Messages -->
                                    <div x-show="successMessage" x-transition
                                        class="mt-4 p-3 rounded-md bg-green-50 text-green-700 dark:bg-green-900/50 dark:text-green-300">
                                        <p x-text="successMessage"></p>
                                    </div>
                                    <div x-show="errorMessage" x-transition
                                        class="mt-4 p-3 rounded-md bg-red-50 text-red-700 dark:bg-red-900/50 dark:text-red-300">
                                        <p x-text="errorMessage"></p>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    <script>
                        function emailTester() {
                            return {
                                testEmail: '{{ auth()->user()->email }}',
                                loading: false,
                                successMessage: null,
                                errorMessage: null,
                                async sendTestEmail() {
                                    if (!this.testEmail) {
                                        this.errorMessage = 'Please enter an email address.';
                                        return;
                                    }
                                    this.loading = true;
                                    this.errorMessage = null;
                                    this.successMessage = null;

                                    try {
                                        const response = await fetch('{{ route("system.settings.test-email") }}', {
                                            method: 'POST',
                                            headers: {
                                                'Content-Type': 'application/json',
                                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                            },
                                            body: JSON.stringify({ test_email: this.testEmail })
                                        });

                                        const data = await response.json();

                                        if (data.success) {
                                            this.successMessage = data.message;
                                        } else {
                                            this.errorMessage = data.message || 'Failed to send test email.';
                                        }
                                    } catch (e) {
                                        this.errorMessage = 'An error occurred while sending the email.';
                                    } finally {
                                        this.loading = false;
                                    }
                                }
                            }
                        }


                    </script>



                    <!-- Section 3: Performance -->
                    <div class="card-modern">
                        <div class="card-header-modern">
                            <div class="card-icon-wrapper">
                                <svg class="card-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="card-title-modern">System Performance</h3>
                                <p class="card-subtitle-modern">Fine-tune refresh rates and caching strategies.</p>
                            </div>
                        </div>
                        <div class="card-body-modern">

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Real-time -->
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Websocket
                                        Refresh (Seconds)</label>
                                    <div class="mt-1">
                                        <input type="number" name="realtime_interval" min="2" max="300"
                                            value="{{ $settings['realtime_interval'] ?? 10 }}"
                                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                        <p class="mt-1 text-xs text-gray-500">Update frequency when connected to
                                            WebSocket.
                                        </p>
                                    </div>
                                </div>
                                <!-- Fallback -->
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Polling
                                        Refresh (Seconds)</label>
                                    <div class="mt-1">
                                        <input type="number" name="fallback_interval" min="5" max="600"
                                            value="{{ $settings['fallback_interval'] ?? 30 }}"
                                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                        <p class="mt-1 text-xs text-gray-500">Update frequency when WebSockets are
                                            disconnected.</p>
                                    </div>
                                </div>

                                <!-- System Status Check (Locked) -->
                                <div x-data="{ 
                                    locked: true, 
                                    unlock() { 
                                        this.locked = false; 
                                        window.dispatchEvent(new CustomEvent('close-modal', { detail: 'status-check-warning' }));
                                        $nextTick(() => $refs.intervalInput.focus()); 
                                    } 
                                }">
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">System Health Check Interval</label>
                                    <div class="mt-1 relative rounded-md shadow-sm w-full">
                                        <input type="number" name="status_check_interval" x-ref="intervalInput" min="5"
                                            max="300" value="{{ $settings['status_check_interval'] ?? 5 }}"
                                            :readonly="locked"
                                            :class="locked ? 'bg-gray-100 text-gray-500 cursor-not-allowed dark:bg-gray-800' : 'bg-white text-gray-900 dark:bg-gray-700 dark:text-white'"
                                            class="block w-full rounded-md border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm dark:border-gray-600">

                                        <div x-show="locked" class="absolute inset-y-0 right-0 flex items-center pr-2">
                                            <button type="button"
                                                @click="$dispatch('open-modal', 'status-check-warning')"
                                                class="bg-gray-200 dark:bg-gray-700 px-2 py-1 text-xs rounded border border-gray-300 dark:border-gray-600 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-600 dark:text-gray-300">Unlock</button>
                                        </div>
                                    </div>

                                    <!-- Warning Modal -->
                                    <x-modal name="status-check-warning" maxWidth="sm" focusable>
                                        <div class="bg-white dark:bg-gray-800 px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                                            <div
                                                class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/20 mb-4">
                                                <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none"
                                                    viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                                </svg>
                                            </div>
                                            <div class="text-center">
                                                <h3
                                                    class="text-base font-semibold leading-6 text-gray-900 dark:text-white">
                                                    Caution Recommended</h3>
                                                <div class="mt-2 text-sm text-gray-500 dark:text-gray-400">Changing
                                                    this value too low might cause high server load. Are you sure?
                                                </div>
                                            </div>
                                            <div class="mt-5 sm:mt-6 grid grid-cols-2 gap-3">
                                                <button type="button" x-on:click="$dispatch('close')"
                                                    class="inline-flex w-full justify-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Cancel</button>
                                                <button type="button" @click="unlock()"
                                                    class="inline-flex w-full justify-center rounded-md bg-red-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-500">Unlock</button>
                                            </div>
                                        </div>
                                    </x-modal>
                                </div>

                            </div>

                            <!-- Status Cache (MOVED TO BOTTOM) -->
                            <div
                                class="pt-6 border-t border-gray-200 dark:border-gray-700 flex items-center justify-between">
                                <div class="flex flex-col">
                                    <span class="text-sm font-medium text-gray-900 dark:text-gray-100">Enable Status
                                        Caching</span>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">If disabled, status shows
                                        "Unknown" until fresh check.</span>
                                </div>
                                <button type="button"
                                    x-data="{ on: {{ ($settings['enable_status_cache'] ?? 1) ? 'true' : 'false' }} }"
                                    @click="on = !on; $refs.cacheInput.value = on ? '1' : '0'"
                                    :class="on ? 'bg-indigo-600' : 'bg-gray-200 dark:bg-gray-700'"
                                    class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:ring-offset-2">
                                    <span aria-hidden="true" :class="on ? 'translate-x-5' : 'translate-x-0'"
                                        class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"></span>
                                    <input type="hidden" name="enable_status_cache" x-ref="cacheInput"
                                        :value="on ? '1' : '0'">
                                </button>
                            </div>

                        </div>
                    </div>



                </div>

                <!-- Footer / Save (Only visible in Configuration Tab) -->
                <div class="flex items-center justify-end gap-x-6 pb-12" x-show="activeTab === 'configuration'">
                    @if (session('success'))
                        <div x-data="{ show: true }" x-show="show" x-transition
                            x-init="setTimeout(() => show = false, 3000)"
                            class="text-sm font-medium text-green-600 dark:text-green-400">
                            {{ session('success') }}
                        </div>
                    @endif
                    <button type="button" id="saveButton" onclick="verifyAndSubmit()"
                        class="rounded-md bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 transition-colors">
                        Save System Settings
                    </button>
                    <!-- Loading Spinner (Hidden by default) -->
                    <div id="verifyingSpinner" class="hidden flex items-center gap-2 text-indigo-600">
                        <svg class="animate-spin h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none"
                            viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4">
                            </circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span class="text-sm font-medium">Verifying reachability...</span>
                    </div>
                </div>

                <!-- Force Save Warning Modal -->
                <div x-data="{ 
                        errorMessage: '',
                        hostname: '',
                        url: '',
                        open(msg, host, link) { 
                            this.errorMessage = msg; this.hostname = host; this.url = link; 
                            window.dispatchEvent(new CustomEvent('open-modal', { detail: 'force-save-modal' }));
                        },
                        confirm() { document.getElementById('saveButton').closest('form').submit(); }
                    }"
                    @open-force-save-modal.window="open($event.detail.error, $event.detail.hostname, $event.detail.url)">

                    <x-modal name="force-save-modal" focusable maxWidth="lg">
                        <div class="bg-white dark:bg-gray-800 px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                            <div class="sm:flex sm:items-start">
                                <div
                                    class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/20 sm:mx-0 sm:h-10 sm:w-10">
                                    <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24"
                                        stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                    </svg>
                                </div>
                                <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
                                    <h3 class="text-base font-semibold leading-6 text-gray-900 dark:text-white">
                                        Verification Failed</h3>
                                    <div class="mt-2">
                                        <p class="text-sm text-gray-500 dark:text-gray-400">
                                            Could not automatically verify access to <span
                                                class="font-mono font-medium text-gray-700 dark:text-gray-300"
                                                x-text="hostname"></span>.
                                        </p>

                                        <div class="mt-3 mb-3">
                                            <a :href="url" target="_blank"
                                                class="inline-flex items-center gap-1 text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400 dark:hover:text-indigo-300 underline">
                                                <span>Open site in new tab to verify manually</span>
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14">
                                                    </path>
                                                </svg>
                                            </a>
                                        </div>

                                        <p class="text-sm text-red-600 dark:text-red-400 font-mono bg-red-50 dark:bg-red-900/10 p-2 rounded text-xs break-all"
                                            x-text="errorMessage"></p>
                                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                                            If you are sure DNS is configured correctly (e.g., using a local IP
                                            or internal DNS), you can force save these settings.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="bg-gray-50 dark:bg-gray-700/50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6">
                            <button type="button" @click="confirm()"
                                class="inline-flex w-full justify-center rounded-md bg-red-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-500 sm:ml-3 sm:w-auto">
                                Proceed Anyway
                            </button>
                            <button type="button" x-on:click="$dispatch('close')"
                                class="mt-3 inline-flex w-full justify-center rounded-md bg-white dark:bg-gray-800 px-3 py-2 text-sm font-semibold text-gray-900 dark:text-gray-300 shadow-sm ring-1 ring-inset ring-gray-300 dark:ring-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 sm:mt-0 sm:w-auto">
                                Cancel
                            </button>
                        </div>
                    </x-modal>
                </div>

            </form>
        </div>
    </div>

    <!-- Uninstall SSL Warning Modal -->


    <!-- Restore Branding Modal -->
    <div x-data="{ type: '' }"
        @open-restore-modal.window="type = $event.detail.type; $dispatch('open-modal', 'restore-branding-modal')">
        <x-modal name="restore-branding-modal" focusable maxWidth="md">
            <div class="bg-white dark:bg-gray-800 px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                <div class="sm:flex sm:items-start">
                    <div
                        class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/20 sm:mx-0 sm:h-10 sm:w-10">
                        <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24"
                            stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                        </svg>
                    </div>
                    <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
                        <h3 class="text-base font-semibold leading-6 text-gray-900 dark:text-white"
                            x-text="'Restore Default ' + type.charAt(0).toUpperCase() + type.slice(1)"></h3>
                        <div class="mt-2">
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                Are you sure you want to restore the default <span x-text="type"></span>? This
                                cannot be undone.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="bg-gray-50 dark:bg-gray-700/50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6">
                <form method="POST" action="{{ route('system.settings.restore') }}">
                    @csrf
                    <input type="hidden" name="type" :value="type">
                    <button type="submit"
                        class="inline-flex w-full justify-center rounded-md bg-red-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-500 sm:ml-3 sm:w-auto">
                        Restore
                    </button>
                </form>
                <button type="button" x-on:click="$dispatch('close')"
                    class="mt-3 inline-flex w-full justify-center rounded-md bg-white dark:bg-gray-800 px-3 py-2 text-sm font-semibold text-gray-900 dark:text-gray-300 shadow-sm ring-1 ring-inset ring-gray-300 dark:ring-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 sm:mt-0 sm:w-auto">
                    Cancel
                </button>
            </div>
        </x-modal>
    </div> <!-- Toast Notification -->
    <div x-data="{ show: false, message: '', type: 'success' }"
        @notify.window="show = true; message = $event.detail.message; type = $event.detail.type || 'success'; setTimeout(() => show = false, 4000)"
        x-show="show" x-transition:enter="transform ease-out duration-300 transition"
        x-transition:enter-start="translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-2"
        x-transition:enter-end="translate-y-0 opacity-100 sm:translate-x-0"
        x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0" x-cloak
        class="fixed bottom-0 right-0 z-50 m-6 max-w-sm w-full bg-white dark:bg-gray-800 shadow-lg rounded-lg pointer-events-auto ring-1 ring-black ring-opacity-5 overflow-hidden">
        <div class="p-4">
            <div class="flex items-start">
                <div class="flex-shrink-0">
                    <svg x-show="type === 'success'" class="h-6 w-6 text-green-400" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <svg x-show="type === 'error'" class="h-6 w-6 text-red-400" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div class="ml-3 w-0 flex-1 pt-0.5">
                    <p class="text-sm font-medium text-gray-900 dark:text-gray-100" x-text="message"></p>
                </div>
                <div class="ml-4 flex-shrink-0 flex">
                    <button @click="show = false"
                        class="bg-transparent rounded-md inline-flex text-gray-400 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        <span class="sr-only">Close</span>
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd"
                                d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                clip-rule="evenodd" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function restoreDefault(type) {
            window.dispatchEvent(new CustomEvent('open-restore-modal', { detail: { type: type } }));
        }






        function verifyAndSubmit() {
            // 2.7.0: the address is not changed here (durgctl url on the host), nothing to verify
            document.getElementById('saveButton').closest('form').submit();
        }
    </script>
</x-app-layout>