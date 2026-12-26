{{-- DURG-CMS sign-in layout: the DURG-FW login "brand board" (navy panel with logo, name,
     orange tagline and feature points on the left; the form in a white card on the right).
     Copied over resources/views/layouts/guest.blade.php by scripts/apply-branding.sh.
     Styles: resources/css/durg-theme.css (body.durg-login). Nothing is loaded from the internet. --}}
@php
    $settings = \App\Models\SystemSetting::all()->pluck('value', 'key');
    $theme = $settings['theme'] ?? 'light';
    $logo = $settings['logo_path'] ?? null;
    $favicon = $settings['favicon_path'] ?? ($settings['icon_path'] ?? asset('favicon.ico'));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ $theme === 'dark' ? 'dark' : '' }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'DURG-CMS') }}</title>
    <link rel="icon" href="{{ $favicon }}">
    <script>
        window.DurgConfig = {
            reverb: {
                key: "{{ env('VITE_REVERB_APP_KEY') }}",
                host: window.location.hostname,   // 2.8.1: same origin, over HTTPS (wss) as the other pages
                port: window.location.port || 443,
                scheme: 'https'
            }
        };
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="manifest" href="{{ route('manifest') }}">
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function () {});
            });
        }
    </script>
</head>

<body class="durg-login font-sans antialiased">
    <aside class="durg-login-brand" aria-label="DURG-CMS">
        <img src="{{ asset('images/durg-cms-full-dark.svg') }}" class="durg-login-brand__logo" alt="">
        <div class="durg-login-brand__name">DURG-CMS</div>
        <div class="durg-login-brand__tagline">Central management for DURG-FW</div>
        <ul class="durg-login-brand__points">
            <li>One console for every DURG-FW site</li>
            <li>Least-privilege API access over the management tunnel</li>
            <li>Policies, tunnels and status across the fleet</li>
            <li>Runs fully air-gapped</li>
        </ul>
    </aside>

    <main class="durg-login-main">
        <div class="durg-login-card">
            @if($logo)
                <img src="{{ $logo }}" class="durg-login-card__logo" alt="Logo">
            @endif
            {{ $slot }}
        </div>
        <p class="durg-login-foot">DURG-CMS &middot; fleet management for DURG-FW firewalls</p>
    </main>

    <!-- PWA install button (as upstream) -->
    <div id="pwa-install-container" style="display: none; position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); z-index: 50;">
        <button id="pwa-install-btn" type="button" class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-3 px-6 rounded-md shadow-lg">
            Install App
        </button>
    </div>
    <script>
        (function () {
            let deferredPrompt;
            const box = document.getElementById('pwa-install-container');
            const btn = document.getElementById('pwa-install-btn');
            window.addEventListener('beforeinstallprompt', function (e) {
                e.preventDefault(); deferredPrompt = e; box.style.display = 'block';
            });
            btn.addEventListener('click', function () {
                box.style.display = 'none';
                if (deferredPrompt) { deferredPrompt.prompt(); deferredPrompt.userChoice.then(function () { deferredPrompt = null; }); }
            });
            window.addEventListener('appinstalled', function () { deferredPrompt = null; box.style.display = 'none'; });
        })();
    </script>
</body>

</html>
