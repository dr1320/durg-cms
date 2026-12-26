<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;

class SystemCustomizationController extends Controller
{
    public function index()
    {
        $settings = SystemSetting::pluck('value', 'key')->toArray();
        // 3.1: secrets never go back to the page
        $settings['smtp_password_set'] = ! empty($settings['smtp_password']);
        unset($settings['smtp_password'], $settings['mailgun_secret']);

        // Add current env values if not in settings DB (for display)
        if (!isset($settings['site_url'])) {
            $url = config('app.url');
            $parsed = parse_url($url);
            $settings['site_url'] = $parsed['host'] ?? $url;
            $settings['site_protocol'] = $parsed['scheme'] ?? 'https';
        }

        // Get current version
        $versionPath = base_path('VERSION');
        $currentVersion = 'v0.0.0';

        if (file_exists($versionPath) && is_readable($versionPath)) {
            $content = @file_get_contents($versionPath);
            if ($content !== false) {
                $currentVersion = trim($content);
            }
        }

        return view('system.customization.index', compact('settings', 'currentVersion'));
    }



    public function update(Request $request)
    {
        $request->validate([
            'logo' => 'nullable|file|max:' . (int) config('durg-security.uploads.logo_max_kb', 512), // DURG: checked and rebuilt by DurgImage
            'favicon' => 'nullable|file|max:' . (int) config('durg-security.uploads.logo_max_kb', 512), // DURG: checked by DurgImage
            'theme' => 'required|in:light,dark',
            'status_check_interval' => 'nullable|integer|min:5|max:300',
            'realtime_interval' => 'nullable|integer|min:2|max:300',
            'fallback_interval' => 'nullable|integer|min:5|max:600',
            'sidebar_bg' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/',
            'sidebar_text' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/',
            'enable_status_cache' => 'nullable|boolean',
            'site_url' => ['nullable', 'string', 'min:3', 'max:255', 'regex:/^[a-zA-Z0-9]([a-zA-Z0-9.\-]*[a-zA-Z0-9])$/'],
            'site_protocol' => 'nullable|in:http,https',
            'mail_driver' => 'nullable|in:smtp,log',
            'smtp_host' => ['nullable', 'required_if:mail_driver,smtp', 'string', 'max:253', 'regex:/^[A-Za-z0-9]([A-Za-z0-9.\-]*[A-Za-z0-9])?$/'],
            'smtp_port' => 'nullable|required_if:mail_driver,smtp|integer|min:1|max:65535',
            'smtp_encryption' => 'nullable|required_if:mail_driver,smtp|in:tls,starttls,none',
            'smtp_username' => 'nullable|string|max:255',
            'smtp_password' => 'nullable|string|max:255',
            'smtp_ca_pem' => 'nullable|string|max:20000',
            'alert_mail_enabled' => 'nullable|in:0,1',
            'alert_mail_to_critical' => 'nullable|string|max:1000',
            'alert_mail_to_high' => 'nullable|string|max:1000',
            'alert_mail_to_warning' => 'nullable|string|max:1000',
            'alert_mail_quiet' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/'],
            'alert_mail_language' => 'nullable|in:en,hi,both',
            'alert_mail_resolved' => 'nullable|in:0,1',
            'mail_from_address' => 'nullable|email',
            'mail_from_name' => 'nullable|string|max:255',
            'dashboard_default_layout' => 'nullable|in:cards,compact,list',
        ]);

        // 2.7.0: the address (site_url) is set on the host with "durgctl url"; nothing to change here

        if ($request->hasFile('logo')) {
            SystemSetting::updateOrCreate(['key' => 'logo_path'], ['value' => \App\Support\DurgImage::store($request->file('logo'), 'logo')]);
        }

        if ($request->hasFile('favicon')) {
            SystemSetting::updateOrCreate(['key' => 'favicon_path'], ['value' => \App\Support\DurgImage::store($request->file('favicon'), 'favicon', true)]);
        }

        SystemSetting::updateOrCreate(['key' => 'theme'], ['value' => $request->theme]);

        // Polling Intervals
        if ($request->filled('status_check_interval')) {
            SystemSetting::updateOrCreate(['key' => 'status_check_interval'], ['value' => $request->status_check_interval]);
        }

        if ($request->filled('realtime_interval')) {
            SystemSetting::updateOrCreate(['key' => 'realtime_interval'], ['value' => $request->realtime_interval]);
        }

        if ($request->filled('fallback_interval')) {
            SystemSetting::updateOrCreate(['key' => 'fallback_interval'], ['value' => $request->fallback_interval]);
        }

        // Sidebar Appearance
        if ($request->filled('sidebar_bg')) {
            SystemSetting::updateOrCreate(['key' => 'sidebar_bg'], ['value' => $request->sidebar_bg]);
        }

        if ($request->filled('sidebar_text')) {
            SystemSetting::updateOrCreate(['key' => 'sidebar_text'], ['value' => $request->sidebar_text]);
        }

        // Dashboard defaults
        if ($request->filled('dashboard_default_layout')) {
            SystemSetting::updateOrCreate(['key' => 'dashboard_default_layout'], ['value' => $request->dashboard_default_layout]);
        }

        if ($request->has('enable_status_cache')) {
            SystemSetting::updateOrCreate(['key' => 'enable_status_cache'], ['value' => $request->enable_status_cache]);
        }

        // Mail (3.1): own SMTP server or NIC only; the password is stored encrypted and only when typed
        if ($request->filled('mail_driver')) {
            SystemSetting::updateOrCreate(['key' => 'mail_driver'], ['value' => $request->mail_driver]);
        }
        foreach (['smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username'] as $k) {
            if ($request->has($k)) {
                SystemSetting::updateOrCreate(['key' => $k], ['value' => (string) $request->input($k)]);
            }
        }
        if ($request->filled('smtp_password')) {
            SystemSetting::updateOrCreate(['key' => 'smtp_password'], ['value' => \Illuminate\Support\Facades\Crypt::encryptString($request->smtp_password)]);
        }
        if ($request->has('smtp_ca_pem')) {
            $pem = trim((string) $request->smtp_ca_pem);
            if ($pem !== '' && ! @openssl_x509_read($pem)) {
                return back()->withInput()->withErrors(['smtp_ca_pem' => 'This is not a PEM certificate.']);
            }
            SystemSetting::updateOrCreate(['key' => 'smtp_ca_pem'], ['value' => $pem]);
        }
        // alert mails (3.1): recipient lists keep only valid addresses
        foreach (\App\Services\DurgAlertMailer::KEYS as $k) {
            if ($request->has($k)) {
                $v = (string) $request->input($k);
                if (str_starts_with($k, 'alert_mail_to_')) {
                    $v = implode(', ', \App\Services\DurgAlertMailer::recipients($v));
                }
                SystemSetting::updateOrCreate(['key' => $k], ['value' => $v]);
            }
        }
        // the Mailgun settings of 3.0 are removed (no cloud mail providers)
        SystemSetting::whereIn('key', ['mailgun_domain', 'mailgun_secret', 'mailgun_endpoint', 'mail_preset'])->delete();

        if ($request->filled('mail_from_address')) {
            SystemSetting::updateOrCreate(['key' => 'mail_from_address'], ['value' => $request->mail_from_address]);
        }

        if ($request->filled('mail_from_name')) {
            SystemSetting::updateOrCreate(['key' => 'mail_from_name'], ['value' => $request->mail_from_name]);
        }

        return redirect()->route('system.settings.index')->with('success', 'Settings updated successfully.');
    }

    public function restore(Request $request)
    {
        $request->validate([
            'type' => 'required|in:logo,favicon',
        ]);

        $key = $request->type === 'logo' ? 'logo_path' : 'favicon_path';

        // Delete the setting to restore default
        SystemSetting::where('key', $key)->delete();

        return redirect()->route('system.settings.index')->with('success', ucfirst($request->type) . ' restored to default.');
    }
    public function testEmail(Request $request)
    {
        $request->validate(['test_email' => 'required|email']);

        try {
            \Illuminate\Support\Facades\Mail::to($request->test_email)->send(new \App\Mail\TestEmail());
            return response()->json(['success' => true, 'message' => 'Test email sent successfully!']);
        } catch (\Throwable $e) {
            // 3.1: say why (TLS, certificate, login, refused) - no secrets are in these messages
            $m = preg_replace('/\s+/', ' ', mb_substr($e->getMessage(), 0, 300));
            return response()->json(['success' => false, 'message' => 'Failed to send the test mail: ' . $m], 500);
        }
    }





}
