<?php

namespace App\Providers;

use App\Services\DurgMail;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

/**
 * DURG-CMS 3.1: mail through the own SMTP server or NIC (DurgMail); otherwise mail is only logged.
 */
class MailConfigServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Mail::extend('durgsmtp', fn () => DurgMail::transport(DurgMail::settings()));
        Config::set('mail.mailers.durgsmtp', ['transport' => 'durgsmtp']);

        if (! Schema::hasTable('system_settings')) {
            return;
        }
        try {
            $s = DurgMail::settings();
            Config::set('mail.default', DurgMail::enabled($s) ? 'durgsmtp' : 'log');
            if (! empty($s['mail_from_address'])) {
                Config::set('mail.from.address', $s['mail_from_address']);
            }
            if (! empty($s['mail_from_name'])) {
                Config::set('mail.from.name', $s['mail_from_name']);
            }
        } catch (\Exception $e) {
            // no database yet: keep the default (log)
        }
    }
}
