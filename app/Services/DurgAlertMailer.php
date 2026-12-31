<?php

namespace App\Services;

use App\Mail\AlertMail;
use App\Models\FirewallAlert;
use App\Models\SystemSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * DURG-CMS 3.1: alert mails.
 *   critical  one mail per new alert, at once, also in quiet hours
 *   high      new high alerts grouped into one mail per run (every 5 minutes); held during quiet hours
 *   warning   one daily summary of the open warnings (08:00)
 *   resolved  optional: one mail listing the mailed alerts that have cleared
 * An alert is mailed once (mailed_at); a still-open alert is never mailed again.
 * Settings (system_settings): alert_mail_enabled 0|1, alert_mail_to_critical / _high / _warning
 * (comma-separated addresses), alert_mail_quiet "22:00-07:00" or empty, alert_mail_language en|hi|both,
 * alert_mail_resolved 0|1. Nothing is sent while mail delivery is off (Settings > Email).
 */
class DurgAlertMailer
{
    public const KEYS = ['alert_mail_enabled', 'alert_mail_to_critical', 'alert_mail_to_high', 'alert_mail_to_warning',
        'alert_mail_quiet', 'alert_mail_language', 'alert_mail_resolved'];

    public array $sent = [];

    private ?array $held = null;

    public function __construct(private ?Carbon $now = null)
    {
        $this->now ??= Carbon::now();
    }

    public static function settings(): array
    {
        return SystemSetting::whereIn('key', self::KEYS)->pluck('value', 'key')->all();
    }

    public static function recipients(?string $list): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $list)),
            fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL))));
    }

    /** "22:00-07:00": is $now inside it (spans midnight when start > end) */
    public static function inQuiet(?string $quiet, Carbon $now): bool
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)-([01]\d|2[0-3]):([0-5]\d)$/', (string) $quiet, $m)) {
            return false;
        }
        $t = $now->hour * 60 + $now->minute;
        $a = (int) $m[1] * 60 + (int) $m[2];
        $b = (int) $m[3] * 60 + (int) $m[4];

        return $a <= $b ? ($t >= $a && $t < $b) : ($t >= $a || $t < $b);
    }

    private static function item(FirewallAlert $a): array
    {
        $fw = $a->firewall;
        $url = null;
        try {
            $url = $fw ? route('firewall.alerts', $fw) : null;
        } catch (\Throwable $e) {
        }

        return ['severity' => $a->severity, 'title' => $a->title, 'detail' => $a->detail, 'advice' => $a->advice,
            'unit' => $fw?->name ?? ('#' . $a->firewall_id), 'company' => $fw?->company?->name,
            'first_seen' => $a->first_seen_at?->timezone(config('app.timezone'))->format('d M Y H:i'), 'url' => $url];
    }

    /**
     * 3.3: open alerts that were not mailed yet, without the units in a maintenance window
     *
     * @return \Illuminate\Database\Eloquent\Builder<FirewallAlert>
     */
    private function due(string $severity): \Illuminate\Database\Eloquent\Builder
    {
        return FirewallAlert::open()->whereNull('mailed_at')->where('severity', $severity)->whereNotIn('firewall_id', $this->held())
            ->with('firewall.company')->orderBy('first_seen_at');
    }

    /** units in a maintenance window; their waiting alerts get one "held" entry in the history */
    private function held(): array
    {
        if ($this->held === null) {
            $this->held = \App\Models\MaintenanceWindow::heldUnits($this->now);
            if ($this->held) {
                FirewallAlert::open()->whereNull('mailed_at')->whereIn('firewall_id', $this->held)
                    ->whereDoesntHave('events', fn ($e) => $e->where('event', 'held'))->get()
                    ->each(fn ($a) => $a->record('held', 'mail held: maintenance window'));
            }
        }

        return $this->held;
    }

    private function mailed(iterable $alerts, string $field = 'mailed_at'): void
    {
        foreach ($alerts as $a) {
            $a->update([$field => $this->now]);
            $a->record('mailed', $field === 'mailed_at' ? null : 'resolved');
        }
    }

    private function send(array $to, string $kind, array $items, string $lang): bool
    {
        if (! $to || ! $items) {
            return false;
        }
        try {
            Mail::to($to)->send(new AlertMail($kind, $items, $lang));
            $this->sent[] = [$kind, count($items), $to];

            return true;
        } catch (\Throwable $e) {
            Log::warning('DURG-CMS alert mail not sent (' . $kind . '): ' . mb_substr($e->getMessage(), 0, 300));

            return false;
        }
    }

    /** every 5 minutes, after the security summary run */
    public function runImmediate(): void
    {
        $s = self::settings();
        if (($s['alert_mail_enabled'] ?? '0') !== '1' || ! DurgMail::enabled(DurgMail::settings())) {
            return;
        }
        $lang = in_array($s['alert_mail_language'] ?? 'en', ['en', 'hi', 'both'], true) ? ($s['alert_mail_language'] ?? 'en') : 'en';   // rc11: no mail at all when the language was never saved

        $toCrit = self::recipients($s['alert_mail_to_critical'] ?? '');
        foreach ($this->due('critical')->get() as $a) {
            if ($this->send($toCrit, 'critical', [self::item($a)], $lang)) {
                $this->mailed([$a]);
            }
        }

        if (! self::inQuiet($s['alert_mail_quiet'] ?? '', $this->now)) {
            $high = $this->due('high')->limit(50)->get();
            if ($high->isNotEmpty() && $this->send(self::recipients($s['alert_mail_to_high'] ?? ''), 'high', $high->map(fn ($a) => self::item($a))->all(), $lang)) {
                $this->mailed($high);
            }
        }

        if (($s['alert_mail_resolved'] ?? '0') === '1') {
            $res = FirewallAlert::whereNotNull('resolved_at')->whereNotNull('mailed_at')->whereNull('resolved_mailed_at')
                ->whereNotIn('firewall_id', $this->held())->with('firewall.company')->limit(50)->get();
            $to = self::recipients(implode(',', [$s['alert_mail_to_critical'] ?? '', $s['alert_mail_to_high'] ?? '']));
            if ($res->isNotEmpty() && $this->send($to, 'resolved', $res->map(fn ($a) => self::item($a))->all(), $lang)) {
                $this->mailed($res, 'resolved_mailed_at');
            }
        }
    }

    /** daily at 08:00: every open warning not mailed yet, in one summary */
    public function runDigest(): void
    {
        $s = self::settings();
        if (($s['alert_mail_enabled'] ?? '0') !== '1' || ! DurgMail::enabled(DurgMail::settings())) {
            return;
        }
        $lang = in_array($s['alert_mail_language'] ?? 'en', ['en', 'hi', 'both'], true) ? ($s['alert_mail_language'] ?? 'en') : 'en';   // rc11: no mail at all when the language was never saved
        $warn = $this->due('warning')->limit(100)->get();
        if ($warn->isNotEmpty() && $this->send(self::recipients($s['alert_mail_to_warning'] ?? ''), 'digest', $warn->map(fn ($a) => self::item($a))->all(), $lang)) {
            $this->mailed($warn);
        }
    }
}
