<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/**
 * DURG-CMS 3.1: mail through any SMTP server the organisation chooses (generic, configured on
 * Settings > Email). No cloud mail API providers (Mailgun, SES, Postmark, Resend were removed).
 *
 * Settings (system_settings): mail_driver smtp|log, smtp_host, smtp_port, smtp_encryption
 * tls (implicit TLS) | starttls (STARTTLS required) | none (plain SMTP, internal relay only),
 * smtp_username and smtp_password (optional, password encrypted), smtp_ca_pem (optional trusted CA,
 * PEM), mail_from_address, mail_from_name. With TLS the server certificate is always verified.
 */
class DurgMail
{
    public const KEYS = ['mail_driver', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username',
        'smtp_password', 'smtp_ca_pem', 'mail_from_address', 'mail_from_name'];

    /** security mode => default port */
    public const ENCRYPTION = ['tls' => 465, 'starttls' => 587, 'none' => 25];

    public static function settings(): array
    {
        $s = SystemSetting::whereIn('key', self::KEYS)->pluck('value', 'key')->all();
        if (! empty($s['smtp_password'])) {
            try {
                $s['smtp_password'] = Crypt::decryptString($s['smtp_password']);
            } catch (\Throwable $e) {
                $s['smtp_password'] = null;
            }
        }

        return $s;
    }

    public static function enabled(array $s): bool
    {
        return ($s['mail_driver'] ?? 'log') === 'smtp' && ! empty($s['smtp_host']);
    }

    public static function caFile(?string $pem): ?string
    {
        if (! $pem || ! @openssl_x509_read($pem)) {
            return null;
        }
        $f = storage_path('app/durg-mail-ca.pem');
        if (! is_file($f) || file_get_contents($f) !== $pem) {
            file_put_contents($f, $pem);
            @chmod($f, 0640);
        }

        return $f;
    }

    public static function transport(array $s): EsmtpTransport
    {
        $enc = array_key_exists($s['smtp_encryption'] ?? '', self::ENCRYPTION) ? $s['smtp_encryption'] : 'starttls';
        $implicit = $enc === 'tls';
        $port = (int) ($s['smtp_port'] ?? 0) ?: self::ENCRYPTION[$enc];
        $t = new EsmtpTransport((string) $s['smtp_host'], $port, $implicit);
        if ($enc === 'starttls') {
            $t->setRequireTls(true);
        } elseif ($enc === 'none') {
            $t->setAutoTls(false);   // plain SMTP as configured (internal relay)
        }
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT];
        if ($ca = self::caFile($s['smtp_ca_pem'] ?? null)) {
            $ssl['cafile'] = $ca;
        }
        $stream = $t->getStream();
        $stream->setStreamOptions(['ssl' => $ssl]);
        $stream->setTimeout(20);
        if (! empty($s['smtp_username'])) {
            $t->setUsername((string) $s['smtp_username']);
            $t->setPassword((string) ($s['smtp_password'] ?? ''));
        }
        $t->setLocalDomain(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'durg-cms.local');

        return $t;
    }
}
