<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    {{-- 3.1 (CC FTA_TAB.1): advisory warning before sign-in, the same text DURG-FW shows (CIS_BANNER) --}}
    @if (config('durg-security.banner'))
        <div role="note" class="mb-4 p-3 rounded-md border border-amber-300 bg-amber-50 text-amber-900 text-sm dark:bg-amber-900/30 dark:text-amber-100 dark:border-amber-700">{{ config('durg-security.banner') }}</div>
    @endif
    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required
                autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required
                autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        @if (\App\Support\DurgCaptcha::enabled())
        <!-- DURG: sign-in security check (DURG-FW GUI_LOGIN_CAPTCHA) -->
        <div class="mt-4" x-data>
            <x-input-label for="durg_captcha" :value="__('Security check')" />
            <div class="mt-1 flex items-center gap-3">
                <img x-ref="img" src="{{ route('durg.captcha') }}" width="244" height="64"
                    alt="{{ __('Security check: type the characters shown in the image') }}"
                    class="h-16 w-auto rounded-md border border-gray-300 dark:border-gray-700">
                <button type="button" @click="$refs.img.src = '{{ route('durg.captcha') }}?n=' + Date.now()"
                    class="text-sm underline text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">{{ __('New image') }}</button>
            </div>
            <x-text-input id="durg_captcha" class="block mt-2 w-full uppercase tracking-widest" type="text" name="durg_captcha"
                required autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="10" />
            <x-input-error :messages="$errors->get('durg_captcha')" class="mt-2" />
        </div>
        @endif

        <!-- Remember Me & Forgot Password -->
        <div class="flex items-center justify-between mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox"
                    class="rounded dark:bg-gray-900 border-gray-300 dark:border-gray-700 text-indigo-600 shadow-sm focus:ring-indigo-500 dark:focus:ring-indigo-600 dark:focus:ring-offset-gray-800"
                    name="remember">
                <span class="ms-2 text-sm text-gray-600 dark:text-gray-400">{{ __('Remember me') }}</span>
            </label>

            @if (Route::has('password.request'))
                <a class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800"
                    href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif
        </div>

        <div class="flex flex-col gap-6 mt-8">
            <x-primary-button class="w-full justify-center py-3 text-base font-semibold tracking-wide">
                {{ __('Log in') }}
            </x-primary-button>

        </div>
    </form>
</x-guest-layout>