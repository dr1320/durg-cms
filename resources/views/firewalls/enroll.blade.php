<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Add DURG-FW from its enrollment file') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 text-gray-900 dark:text-gray-100">
                <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">
                    On the firewall, <strong>System &rsaquo; DURG-CMS</strong> (or <code>durg-cms-enroll</code> on its console)
                    makes an enrollment file encrypted to this DURG-CMS. Upload it here: the firewall is added with its
                    API key, certificate pin, privilege tier and API user expiry. Nobody sees or types the key.
                    Uploading a newer file of a known site (after <em>Renew</em> on the firewall) installs its new key.
                </p>

                @unless ($keypair)
                    <div class="mb-4 p-3 rounded border border-red-300 bg-red-50 text-red-800 dark:bg-red-950/30 dark:border-red-800 dark:text-red-200 text-sm">
                        This DURG-CMS has no enrollment keypair yet. On the DURG-CMS host run
                        <code>sudo durgctl enroll-keygen</code>, then give its certificate to the firewalls.
                    </div>
                @endunless

                <form action="{{ route('firewalls.enroll.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label for="enrollment_file" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Enrollment file (<code>durg-cms-enroll-&lt;site&gt;-&lt;date&gt;.p7m</code>)</label>
                        <input type="file" name="enrollment_file" id="enrollment_file" required accept=".p7m,application/pkcs7-mime"
                            class="mt-1 block w-full text-sm text-gray-900 dark:text-gray-300 border border-gray-300 dark:border-gray-700 rounded-md">
                        @error('enrollment_file')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="company_id" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Group (for a new site)</label>
                        @if ($companies->count() > 1)
                            <select name="company_id" id="company_id"
                                class="mt-1 block w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                <option value="">{{ __('Choose...') }}</option>
                                @foreach ($companies as $c)
                                    <option value="{{ $c->id }}" @selected(old('company_id') == $c->id)>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        @elseif ($companies->count() === 1)
                            <input type="hidden" name="company_id" value="{{ $companies->first()->id }}">
                            <input type="text" disabled value="{{ $companies->first()->name }}"
                                class="mt-1 block w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-700 dark:text-gray-400 text-sm">
                        @else
                            <p class="text-sm text-red-600 mt-1">{{ __('Create a group first.') }}</p>
                        @endif
                        @error('company_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="name" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Name (optional; default: the firewall's host name)</label>
                            <input type="text" name="name" id="name" maxlength="255" value="{{ old('name') }}"
                                class="mt-1 block w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                        </div>
                        <div>
                            <label for="address" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Address / site location (optional)</label>
                            <input type="text" name="address" id="address" maxlength="255" value="{{ old('address') }}"
                                class="mt-1 block w-full rounded-md shadow-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                        </div>
                    </div>

                    <div class="flex items-start gap-2">
                        <input type="checkbox" name="moved" id="moved" value="1" class="mt-1" {{ old('moved') ? 'checked' : '' }}>
                        <label for="moved" class="text-sm text-gray-700 dark:text-gray-300">The firewall moved to a new management address
                            <span class="block text-xs text-gray-500 dark:text-gray-400">Tick only when renewing a firewall whose address changed. A renewal with another address is refused without it, so a second unit with the same site name cannot take over an existing record.</span></label>
                    </div>

                    <div class="flex items-center gap-3">
                        <x-primary-button>{{ __('Import') }}</x-primary-button>
                        <a href="{{ route('firewalls.index') }}"><x-secondary-button type="button">{{ __('Cancel') }}</x-secondary-button></a>
                    </div>
                </form>
            </div>

            <p class="text-xs text-gray-500 dark:text-gray-400">
                Without an enrollment file (e.g. a unit set up by hand), use
                <a href="{{ route('firewalls.create') }}" class="underline">manual entry</a>.
                On the DURG-CMS host, <code>sudo durgctl enroll-import FILE.p7m --group NAME</code> does the same as this page.
            </p>
        </div>
    </div>
</x-app-layout>
