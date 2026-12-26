<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * DURG-CMS 3.1: one alert mail - a critical alert, a group of high alerts, the daily warning digest,
 * or resolved alerts. English, Hindi or both. All alert text is escaped by Blade ({{ }}).
 */
class AlertMail extends Mailable
{
    use Queueable;

    /** @param array<int, array> $items  each: severity, title, detail, unit, company, first_seen, advice, url */
    public function __construct(public string $kind, public array $items, public string $language = 'en')
    {
    }

    public static function subjectFor(string $kind, array $items): string
    {
        $n = count($items);
        $first = $items[0] ?? [];
        return match ($kind) {
            'critical' => '[CRITICAL] ' . ($first['unit'] ?? '') . ': ' . ($first['title'] ?? ''),
            'high' => "[HIGH] {$n} new alert" . ($n === 1 ? '' : 's') . ' on ' . count(array_unique(array_column($items, 'unit'))) . ' firewall(s)',
            'digest' => "[DURG-CMS] Daily summary: {$n} open warning" . ($n === 1 ? '' : 's'),
            'resolved' => "[RESOLVED] {$n} alert" . ($n === 1 ? '' : 's') . ' cleared',
            default => '[DURG-CMS] Alerts',
        };
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: mb_substr(self::subjectFor($this->kind, $this->items), 0, 180));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.durg-alert', text: 'emails.durg-alert-text');
    }
}
