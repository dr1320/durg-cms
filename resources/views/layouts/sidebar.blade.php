<!-- Mobile Backdrop -->
<div x-show="sidebarOpen" @click="sidebarOpen = false" x-transition:enter="transition-opacity ease-linear duration-300"
    x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
    x-transition:leave="transition-opacity ease-linear duration-300" x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0" class="fixed inset-0 bg-gray-900/80 z-40 md:hidden" style="display: none;"></div>

@php
    $sidebarBg = $settings['sidebar_bg'] ?? '#0B2D5B'; // DURG-FW navy
    $sidebarText = $settings['sidebar_text'] ?? '#D6E0F0';

    // Determine if background is light or dark for contrast logic
    $hex = str_replace('#', '', $sidebarBg);
    if (strlen($hex) == 3) {
        $r = hexdec(substr($hex, 0, 1) . substr($hex, 0, 1));
        $g = hexdec(substr($hex, 1, 1) . substr($hex, 1, 1));
        $b = hexdec(substr($hex, 2, 1) . substr($hex, 2, 1));
    } else {
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
    }
    $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
    $isLight = ($yiq >= 128);

    // Dynamic contrast colors
    $headerOverlay = $isLight ? 'rgba(0,0,0,0.05)' : 'rgba(0,0,0,0.2)';
    $hoverOverlay = $isLight ? 'rgba(0,0,0,0.05)' : 'rgba(255,255,255,0.1)';
    $activeOverlay = $isLight ? 'rgba(0,0,0,0.1)' : 'rgba(0,0,0,0.4)';
    $borderColor = $isLight ? 'rgba(0,0,0,0.1)' : 'rgba(255,255,255,0.1)';
@endphp
<style>
    .sidebar-container {
        background-color:
            {{ $sidebarBg }}
            !important;
        border-right-color:
            {{ $borderColor }}
            !important;
    }

    .sidebar-header {
        background-color:
            {{ $headerOverlay }}
            !important;
    }

    .sidebar-nav-item,
    .sidebar-text {
        color:
            {{ $sidebarText }}
            !important;
    }

    .sidebar-nav-item {
        transition: all 0.2s;
    }

    .sidebar-nav-item svg {
        color: currentColor !important;
        opacity: 0.7;
    }

    .sidebar-nav-item:hover {
        background-color:
            {{ $hoverOverlay }}
            !important;
        opacity: 1;
    }

    .sidebar-nav-item:hover svg {
        opacity: 1;
    }

    .sidebar-nav-item.active {
        background-color:
            {{ $activeOverlay }}
            !important;
        font-weight: 600;
        opacity: 1;
    }

    .sidebar-nav-item.active svg {
        opacity: 1;
    }

    .sidebar-border {
        border-color:
            {{ $borderColor }}
            !important;
    }
</style>

<div :class="[collapsed ? 'md:w-16' : 'md:w-64', sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0']"
    class="sidebar-container {{ empty($settings['sidebar_bg']) ? 'durg-default-sidebar' : '' }} fixed inset-y-0 left-0 z-50 flex flex-col h-full border-r transition-all duration-300 ease-in-out md:relative shadow-xl md:shadow-none w-64">

    <!-- Logo / Toggle -->
    <div class="sidebar-header flex items-center justify-between h-16 shrink-0 px-4">
        <a href="{{ route('dashboard') }}" x-show="!collapsed" class="transition-opacity duration-300 md:block hidden">
            @if(isset($settings['logo_path']))
                <img src="{{ $settings['logo_path'] }}" class="block h-9 w-auto" alt="Logo">
            @else
                <img src="{{ asset('images/logo.png') }}" class="block h-9 w-auto" alt="Logo">
            @endif
        </a>
        <!-- Mobile: Show Logo always in drawer -->
        <a href="{{ route('dashboard') }}" class="md:hidden block">
            @if(isset($settings['logo_path']))
                <img src="{{ $settings['logo_path'] }}" class="block h-8 w-auto" alt="Logo">
            @else
                <img src="{{ asset('images/logo.png') }}" class="block h-8 w-auto" alt="Logo">
            @endif
        </a>

        <!-- Desktop Toggle -->
        <button @click="collapsed = !collapsed"
            class="hidden md:block text-gray-400 hover:text-white focus:outline-none">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
        <!-- Mobile Close Button -->
        <button @click="sidebarOpen = false" class="md:hidden text-gray-400 hover:text-white focus:outline-none">
            <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    <!-- Navigation Links -->
    <div class="flex flex-col flex-1 overflow-y-auto">
        <nav class="flex-1 px-2 py-4 space-y-1">
            <a href="{{ route('home') }}"
                class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('home') ? 'active' : '' }}">
                <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 11.5 12 4l9 7.5M5.5 10v10h5v-6h3v6h5V10" />
                </svg>
                <span :class="collapsed ? 'md:hidden' : 'block'"
                    class="transition-opacity duration-300">{{ __('Home') }}</span>
            </a>

            <a href="{{ route('dashboard') }}"
                class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none"
                    viewBox="0 0 24 24" stroke="currentColor">
                    <path fill="currentColor" stroke="none" d="M19 5v2h-4V5zM9 5v6H5V5zm10 8v6h-4v-6zM9 17v2H5v-2zM21 3h-8v6h8zM11 3H3v10h8zm10 8h-8v10h8zm-10 4H3v6h8z" />
                </svg>
                <span :class="collapsed ? 'md:hidden' : 'block'"
                    class="transition-opacity duration-300">{{ __('Dashboard') }}</span>
            </a>

            <a href="{{ route('firewalls.index') }}"
                class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('firewalls.*') ? 'active' : '' }}">
                <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none"
                    viewBox="0 0 24 24" stroke="currentColor">
                    <path fill="currentColor" stroke="none" d="m22.14 15.34-.02.01c.23.28.43.59.58.92l.09.19c.71 1.69.21 3.64-1.1 4.86-1.19 1.09-2.85 1.38-4.39 1.18-1.46-.18-2.8-1.1-3.57-2.37-.23-.39-.43-.83-.53-1.28-.13-.35-.17-.73-.2-1.1-.09-1.6.55-3.3 1.76-4.3-.55 1.21-.42 2.72.39 3.77l.11.13c.14.12.31.15.47.09.15-.06.27-.21.27-.37l-.07-.24c-.88-2.33-.14-5.03 1.73-6.56.51-.42 1.14-.8 1.8-.97-.68 1.36-.46 3.14.63 4.2.46.5 1.02.79 1.49 1.23zM19.86 20l-.01-.03c.45-.39.7-1.06.68-1.66L20.5 18c-.2-1-1.07-1.34-1.63-2.07l-.43-.78c-.22.5-.24.97-.15 1.51.1.57.32 1.06.21 1.65-.16.65-.67 1.3-1.56 1.51.5.49 1.31.88 2.12.6.26-.07.59-.26.8-.42M3 16h8.06L11 17c0 1.41.36 2.73 1 3.88V21H3zm-1-6h6v5H2zm7 0h6v.07A8.03 8.03 0 0 0 11.25 15H9zM3 4h8v5H3zm9 0h9v5h-9z" />
                </svg>
                <span :class="collapsed ? 'md:hidden' : 'block'"
                    class="transition-opacity duration-300">{{ __('Firewalls') }}</span>
            </a>

            {{-- DURG-CMS 3.0.0: security reports --}}
            <a href="{{ route('reports.fleet') }}"
                class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span :class="collapsed ? 'md:hidden' : 'block'" class="transition-opacity duration-300">{{ __('Reports') }}</span>
            </a>

            {{-- DURG-CMS 3.3: change plans --}}
            <a href="{{ route('changes.index') }}"
                class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('changes.*') ? 'active' : '' }}">
                <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                </svg>
                <span :class="collapsed ? 'md:hidden' : 'block'" class="transition-opacity duration-300">{{ __('Changes') }}</span>
            </a>

            {{-- DURG-CMS 3.3: maintenance windows --}}
            @if(Auth::user()->isAdmin())
                <a href="{{ route('exposure.index') }}"
                    class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('exposure.*') ? 'active' : '' }}">
                    <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                    <span :class="collapsed ? 'md:hidden' : 'block'" class="transition-opacity duration-300">{{ __('Exposure') }}</span>
                </a>
                <a href="{{ route('maintenance.index') }}"
                    class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('maintenance.*') ? 'active' : '' }}">
                    <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span :class="collapsed ? 'md:hidden' : 'block'" class="transition-opacity duration-300">{{ __('Maintenance') }}</span>
                </a>
            @endif

            {{-- DURG-CMS 3.2: the fleet update channel (signature packs, firmware) --}}
            @if(Auth::user()->isGlobalAdmin())
                {{-- DURG-CMS 3.3: capabilities and drift of the fleet --}}
                <a href="{{ route('capabilities.index') }}"
                    class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('capabilities.*') ? 'active' : '' }}">
                    <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 012-2h2a2 2 0 012 2M9 5a2 2 0 002 2h2a2 2 0 002-2m-6 9l2 2 4-4" />
                    </svg>
                    <span :class="collapsed ? 'md:hidden' : 'block'" class="transition-opacity duration-300">{{ __('Capabilities') }}</span>
                </a>
                <a href="{{ route('updates.index', 'signatures') }}"
                    class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('updates.*') ? 'active' : '' }}">
                    <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4zm0 5v6m-3-3l3 3 3-3" />
                    </svg>
                    <span :class="collapsed ? 'md:hidden' : 'block'" class="transition-opacity duration-300">{{ __('Updates') }}</span>
                </a>
            @endif

            @if(Auth::user()->isAdmin() || Auth::user()->isUser())
                <a href="{{ route('companies.index') }}"
                    class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('companies.*') ? 'active' : '' }}">
                    <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path fill="currentColor" stroke="none" d="M19 3v18h-6v-3.5h-2V21H5V3zm-4 4h2V5h-2zm-4 0h2V5h-2zM7 7h2V5H7zm8 4h2V9h-2zm-4 0h2V9h-2zm-4 0h2V9H7zm8 4h2v-2h-2zm-4 0h2v-2h-2zm-4 0h2v-2H7zm8 4h2v-2h-2zm-8 0h2v-2H7zM21 1H3v22h18z" />
                    </svg>
                    <span :class="collapsed ? 'md:hidden' : 'block'"
                        class="transition-opacity duration-300">{{ Auth::user()->isGlobalAdmin() ? __('Groups') : __('Group') }}</span>
                </a>
                <a href="{{ route('users.index') }}"
                    class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('users.*') ? 'active' : '' }}">
                    <svg class="mr-3 h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path fill="currentColor" stroke="none" d="M13.07 10.41a5 5 0 0 0 0-5.82A3.4 3.4 0 0 1 15 4a3.5 3.5 0 0 1 0 7 3.4 3.4 0 0 1-1.93-.59M5.5 7.5A3.5 3.5 0 1 1 9 11a3.5 3.5 0 0 1-3.5-3.5m2 0A1.5 1.5 0 1 0 9 6a1.5 1.5 0 0 0-1.5 1.5M16 17v2H2v-2s0-4 7-4 7 4 7 4m-2 0c-.14-.78-1.33-2-5-2s-4.93 1.31-5 2m11.95-4A5.32 5.32 0 0 1 18 17v2h4v-2s0-3.63-6.06-4Z" />
                    </svg>
                    <span :class="collapsed ? 'md:hidden' : 'block'"
                        class="transition-opacity duration-300">{{ __('Users') }}</span>
                </a>

                @if(Auth::user()->isGlobalAdmin())
                    <a href="{{ route('system.settings.index') }}"
                        class="group flex items-center px-2 py-2 text-base font-medium rounded-md sidebar-nav-item {{ request()->routeIs('system.settings.*') ? 'active' : '' }}">
                        <div class="relative mr-3">
                            <svg class="h-6 w-6 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path fill="currentColor" stroke="none" d="M12 8a4 4 0 0 1 4 4 4 4 0 0 1-4 4 4 4 0 0 1-4-4 4 4 0 0 1 4-4m0 2a2 2 0 0 0-2 2 2 2 0 0 0 2 2 2 2 0 0 0 2-2 2 2 0 0 0-2-2m-2 12c-.25 0-.46-.18-.5-.42l-.37-2.65c-.63-.25-1.17-.59-1.69-.99l-2.49 1.01c-.22.08-.49 0-.61-.22l-2-3.46a.493.493 0 0 1 .12-.64l2.11-1.66L4.5 12l.07-1-2.11-1.63a.493.493 0 0 1-.12-.64l2-3.46c.12-.22.39-.31.61-.22l2.49 1c.52-.39 1.06-.73 1.69-.98l.37-2.65c.04-.24.25-.42.5-.42h4c.25 0 .46.18.5.42l.37 2.65c.63.25 1.17.59 1.69.98l2.49-1c.22-.09.49 0 .61.22l2 3.46c.13.22.07.49-.12.64L19.43 11l.07 1-.07 1 2.11 1.63c.19.15.25.42.12.64l-2 3.46c-.12.22-.39.31-.61.22l-2.49-1c-.52.39-1.06.73-1.69.98l-.37 2.65c-.04.24-.25.42-.5.42zm1.25-18-.37 2.61c-1.2.25-2.26.89-3.03 1.78L5.44 7.35l-.75 1.3L6.8 10.2a5.55 5.55 0 0 0 0 3.6l-2.12 1.56.75 1.3 2.43-1.04c.77.88 1.82 1.52 3.01 1.76l.37 2.62h1.52l.37-2.61c1.19-.25 2.24-.89 3.01-1.77l2.43 1.04.75-1.3-2.12-1.55c.4-1.17.4-2.44 0-3.61l2.11-1.55-.75-1.3-2.41 1.04a5.42 5.42 0 0 0-3.03-1.77L12.75 4z" />
                            </svg>
                            @if($updateAvailable ?? false)
                                <span
                                    class="absolute top-0 right-0 block h-2.5 w-2.5 rounded-full ring-2 ring-white bg-red-500 transform translate-x-1/2 -translate-y-1/2"></span>
                            @endif
                        </div>
                        <span :class="collapsed ? 'md:hidden' : 'block'"
                            class="transition-opacity duration-300">{{ __('Settings') }}</span>
                    </a>
                @endif

            @endif

            <!-- User Dropdown (Moved to Footer) -->
        </nav>

    </div>

    <!-- User Profile (Fixed Footer) -->
    <div class="border-t sidebar-border p-2">
        <div class="relative" x-data="{
                userOpen: false,
                canInstall: false,
                theme: '{{ Auth::user()->theme_preference ?? 'default' }}',
                systemTheme: '{{ $systemTheme ?? ($settings['theme'] ?? 'light') }}',

                applyTheme() {
                    let dark;
                    if      (this.theme === 'dark')    dark = true;
                    else if (this.theme === 'light')   dark = false;
                    else if (this.theme === 'auto')    dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                    else                               dark = this.systemTheme === 'dark'; // 'default'
                    document.documentElement.classList.toggle('dark', dark);
                },

                setTheme(mode) {
                    this.theme = mode;
                    this.applyTheme();
                    fetch('{{ route('profile.theme') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: JSON.stringify({ theme_preference: mode })
                    });
                },

                init() {
                    // Re-apply when OS preference changes (only matters in Auto mode)
                    window.matchMedia('(prefers-color-scheme: dark)')
                        .addEventListener('change', () => {
                            if (this.theme === 'auto') this.applyTheme();
                        });
                }
             }"
            @pwa-ready.window="canInstall = true"
            @appinstalled.window="canInstall = false"
            @pwa-installed.window="canInstall = false">
            <button @click="userOpen = !userOpen"
                class="group flex w-full items-center px-2 py-2 text-sm font-medium rounded-lg sidebar-nav-item focus:outline-none">
                <svg class="mr-3 h-8 w-8 rounded-full flex-shrink-0 text-gray-400 border border-gray-500/30 p-1"
                    fill="currentColor" viewBox="0 0 24 24">
                    <path
                        d="M24 20.993V24H0v-2.996A14.977 14.977 0 0112.004 15c4.904 0 9.26 2.354 11.996 5.993zM16.002 8.999a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <div :class="collapsed ? 'md:hidden' : 'block'"
                    class="flex-1 text-left flex flex-col min-w-0 transition-opacity duration-300">
                    <span class="truncate font-semibold">{{ Auth::user()->name }}</span>
                    <span class="truncate text-[10px] opacity-70">View Profile</span>
                </div>
                <!-- Remove Chevron for cleaner look, or keep? Keeping for affordance -->
                <svg x-show="!collapsed" class="ml-auto h-4 w-4 opacity-50 transform transition-transform duration-200"
                    :class="{ 'rotate-180': userOpen }" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                    fill="currentColor">
                    <path fill-rule="evenodd"
                        d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                        clip-rule="evenodd" />
                </svg>
            </button>

            <!-- Dropdown Menu -->
            <div x-show="userOpen" @click.away="userOpen = false"
                class="sidebar-container absolute left-0 bottom-full mb-2 w-60 rounded-lg shadow-xl border sidebar-border py-1 z-50 overflow-hidden"
                style="display: none;" x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="transform opacity-0 scale-95 translate-y-2"
                x-transition:enter-end="transform opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="transform opacity-100 scale-100 translate-y-0"
                x-transition:leave-end="transform opacity-0 scale-95 translate-y-2">

                <div class="px-4 py-3 border-b sidebar-border">
                    <p class="text-sm sidebar-text">Signed in as</p>
                    <p class="text-sm font-bold truncate sidebar-text">{{ Auth::user()->email }}</p>
                </div>

                <!-- Appearance / Theme Switcher -->
                <div class="px-3 py-2.5 border-b sidebar-border">
                    <p class="text-[10px] font-semibold uppercase tracking-wider opacity-50 sidebar-text mb-1.5">Appearance</p>
                    <div class="grid grid-cols-2 gap-1 p-0.5 rounded-lg bg-black/5 dark:bg-white/5">

                        {{-- Default: inherit admin's system setting --}}
                        <button @click="setTheme('default')"
                            :class="theme === 'default'
                                ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm'
                                : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                            class="flex items-center justify-center gap-1.5 text-xs py-1.5 px-2 rounded-md transition-all duration-150 font-medium"
                            title="Use the organization's theme setting">
                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z" />
                            </svg>
                            Default
                        </button>

                        {{-- Auto: follow OS prefers-color-scheme --}}
                        <button @click="setTheme('auto')"
                            :class="theme === 'auto'
                                ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm'
                                : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                            class="flex items-center justify-center gap-1.5 text-xs py-1.5 px-2 rounded-md transition-all duration-150 font-medium"
                            title="Follow your OS / browser preference">
                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0H3" />
                            </svg>
                            Auto
                        </button>

                        {{-- Light --}}
                        <button @click="setTheme('light')"
                            :class="theme === 'light'
                                ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm'
                                : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                            class="flex items-center justify-center gap-1.5 text-xs py-1.5 px-2 rounded-md transition-all duration-150 font-medium"
                            title="Always use light mode">
                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                            </svg>
                            Light
                        </button>

                        {{-- Dark --}}
                        <button @click="setTheme('dark')"
                            :class="theme === 'dark'
                                ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm'
                                : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                            class="flex items-center justify-center gap-1.5 text-xs py-1.5 px-2 rounded-md transition-all duration-150 font-medium"
                            title="Always use dark mode">
                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                            </svg>
                            Dark
                        </button>

                    </div>
                </div>

                <a href="{{ route('profile.edit') }}"
                    class="block px-4 py-2 text-sm sidebar-nav-item hover:font-semibold">
                    {{ __('Profile Settings') }}
                </a>

                <!-- Persistent PWA Install Link -->
                <a href="#" @click.prevent="window.pwaInstall()" x-show="canInstall" style="display: none;"
                    class="block px-4 py-2 text-sm sidebar-nav-item hover:font-semibold text-indigo-400">
                    {{ __('Install App') }}
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <a href="{{ route('logout') }}" onclick="event.preventDefault(); this.closest('form').submit();"
                        class="block px-4 py-2 text-sm sidebar-nav-item hover:font-semibold">
                        {{ __('Log Out') }}
                    </a>
                </form>

                <div class="border-t sidebar-border mt-1 pt-1 pb-1 px-4">
                    @php
                        $sidebarVersionPath = base_path('VERSION');
                        $sidebarVersion = 'v0.0.0';
                        if (file_exists($sidebarVersionPath) && is_readable($sidebarVersionPath)) {
                            $sidebarVersionContent = @file_get_contents($sidebarVersionPath);
                            if ($sidebarVersionContent !== false) {
                                $sidebarVersion = trim($sidebarVersionContent);
                            }
                        }
                    @endphp
                    <p class="text-[10px] text-center opacity-50 sidebar-text">{{ $sidebarVersion }}</p>
                </div>
            </div>
        </div>
    </div>
    <div x-data="{ 
            wsStatus: 'checking', 
            systemStatus: { queue: true, database: true },
    backendChecked: false,
    wsChecked: false,
    _loading: true,

    get loading() {
    return this._loading;
    },

    get isCritical() {
    return !this.systemStatus.database || !this.systemStatus.queue;
    },

    get isDegraded() {
    // If it's not healthy and not critical, it's degraded (includes connecting/retrying)
    return !this.isCritical && this.wsStatus !== 'connected';
    },

    get isHealthy() {
    return !this.isCritical && !this.isDegraded && this.wsStatus === 'connected';
    },

    get statusText() {
    if (this.loading || this.wsStatus === 'checking') return 'Checking...';

    if (this.isCritical) {
    if (!this.systemStatus.database) return 'Database Error';
    return 'Queue Error';
    }

    // if (this.wsStatus === 'connecting') return 'Connecting...';
    if (this.isHealthy) return 'System Online';
    return 'System Degraded';
    },

    tryFinishLoading() {
    // Only stop loading if both checks have reported in at least once
    if (this.backendChecked && this.wsChecked) {
    // unexpected aesthetic delay to prevent flash if it happens too fast (optional, but requested)
    // actually user wants skeleton, so immediate is fine if accurate.
    this._loading = false;
    }
    },

    checkBackend() {
    fetch('{{ route('system.status') }}', {
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(res => {
        if (res.status === 401 || res.status === 419) {
             // Session expired, do not parse JSON, just fail quietly
             throw new Error('Unauthenticated');
        }
        return res.json();
    })
    .then(data => {
    this.systemStatus = data;
    this.backendChecked = true;
    this.tryFinishLoading();
    })
    .catch(() => {
    this.systemStatus = { queue: false, database: false };
    this.backendChecked = true;
    this.tryFinishLoading();
    });
    },

    init() {
    // Database Sync Interval
    const dbInterval = {{ ($settings['status_check_interval'] ?? 30) * 1000 }};
    console.log('[Sidebar] DB Interval:', dbInterval);

    // Dynamic WS Intervals (match Dashboard logic)
    this.realtimeMs = {{ ($settings['realtime_interval'] ?? 10) * 1000 }};
    this.fallbackMs = {{ ($settings['fallback_interval'] ?? 30) * 1000 }};

    // 1. Start Backend Check
    this.checkBackend();
    setInterval(() => { this.checkBackend() }, dbInterval);

    // 2. Real-time Push Update (Instant Feedback)
    window.updateSystemStatus = (status) => {
    this.wsStatus = status;
    this.wsChecked = true;
    this.tryFinishLoading();
    };

    // 2. Start WebSocket Check
    const bindEcho = () => {
    if (window.Echo && window.Echo.connector && window.Echo.connector.pusher) {
    const connection = window.Echo.connector.pusher.connection;
    let rawState = connection.state;
    this.wsStatus = (rawState === 'unavailable' || rawState === 'failed') ? 'disconnected' : rawState;

    // Mark WS as checked if it's in a definitive state or if it's connected
    // Only mark definitively checked if we have a final state (hide 'connecting' behind skeleton)
    if (this.wsStatus === 'connected' || this.wsStatus === 'disconnected') {
    this.wsChecked = true;
    }
    this.tryFinishLoading();

    // Aggressive Reconnection Logic:
    // If we are stuck in 'disconnected' or 'unavailable', force a reconnection attempt.
    // This overrides Pusher's default backoff strategy to ensure we pick up the server ASAP.
    if (this.wsStatus === 'disconnected' || this.wsStatus === 'unavailable') {
    // Only force if we haven't just tried (simple throttle handled by the interval)
    connection.connect();
    }
    }
    };

    // Poll WS state
    // Dynamic WebSocket Polling
    const runWsCheck = () => {
    bindEcho();

    // Determine delay: Always use realtimeMs (fast) to ensure quick recovery (User Request)
    const delay = this.realtimeMs;

    this.wsTimer = setTimeout(runWsCheck, delay);
    };

    // Initial quick check for WS (give it 500ms to initialize Echo)
    this.wsTimer = setTimeout(() => { runWsCheck(); }, 500);

    // 3. Safety Timeout (max 4s)
    setTimeout(() => {
    this.backendChecked = true;
    this.wsChecked = true;
    this._loading = false;
    }, 2500);
    }
    }" class="sidebar-header p-4 border-t sidebar-border shadow-inner group relative">

        <!-- Tooltip (Relative Status Card) -->
        <div x-show="!loading && !isHealthy && !collapsed" style="display: none;"
            class="sidebar-container w-full p-2 text-[10px] text-gray-400 border sidebar-border rounded-md space-y-1 mb-3">
            <div class="flex justify-between">
                <span>Websocket:</span>
                <span class="uppercase" :class="{
                           'text-green-400': wsStatus === 'connected',
                           'text-gray-200': wsStatus === 'connecting',
                           'text-yellow-400': wsStatus !== 'connected' && wsStatus !== 'connecting'
                       }" x-text="wsStatus"></span>
            </div>
            <div class="flex justify-between"><span>Database:</span> <span
                    :class="systemStatus.database ? 'text-green-400' : 'text-red-400'"
                    x-text="systemStatus.database ? 'OK' : 'Error'"></span></div>
            <div class="flex justify-between"><span>Queue:</span> <span
                    :class="systemStatus.queue ? 'text-green-400' : 'text-red-400'"
                    x-text="systemStatus.queue ? 'OK' : 'Error'"></span></div>
        </div>

        <div class="flex items-center" :class="collapsed ? 'justify-center' : 'justify-start'">

            <!-- Skeleton Loader -->
            <template x-if="loading">
                <div class="flex items-center w-full">
                    <div class="h-3 w-3 bg-gray-600 rounded-full animate-pulse flex-shrink-0"></div>
                    <div :class="collapsed ? 'md:hidden' : 'block'" class="ml-3 flex flex-col justify-center h-4 w-28">
                        <div class="h-2 bg-gray-600 rounded animate-pulse w-full"></div>
                    </div>
                </div>
            </template>

            <!-- Actual Content -->
            <template x-if="!loading">
                <div class="flex items-center">
                    <!-- Icon -->
                    <div class="relative flex h-3 w-3">
                        <span x-show="isHealthy"
                            class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                        <span x-show="isDegraded"
                            class="animate-pulse absolute inline-flex h-full w-full rounded-full bg-yellow-400 opacity-75"></span>
                        <span x-show="isCritical"
                            class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>

                        <span class="relative inline-flex rounded-full h-3 w-3 transition-colors duration-300" :class="{
                                'bg-green-500': isHealthy,
                                'bg-red-500': isCritical,
                                'bg-yellow-500': isDegraded
                            }"></span>
                    </div>

                    <!-- Text -->
                    <div :class="collapsed ? 'md:hidden' : 'block'" class="ml-3 flex flex-col">
                        <span class="text-xs font-medium uppercase tracking-wider transition-colors duration-300"
                            :class="{
                                'text-green-400': isHealthy,
                                'text-red-400': isCritical,
                                'text-yellow-400': isDegraded
                            }" x-text="statusText"></span>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>