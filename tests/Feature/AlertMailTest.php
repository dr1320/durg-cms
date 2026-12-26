<?php

namespace Tests\Feature;

use App\Mail\AlertMail;
use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\SystemSetting;
use App\Services\DurgAlertMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/* DURG-CMS 3.1: alert mails - critical at once, high grouped (quiet hours), warnings daily, mailed once */
class AlertMailTest extends TestCase
{
    use RefreshDatabase;

    private Firewall $fw;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $c = Company::create(['name' => 'Western Region']);
        $this->fw = Firewall::create(['name' => 'Pune-02', 'netgate_id' => 'pune-02', 'url' => 'https://192.0.2.1',
            'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c->id]);
        foreach (['mail_driver' => 'smtp', 'smtp_host' => 'mail.example.gov.in', 'smtp_port' => '465', 'smtp_encryption' => 'tls',
                     'alert_mail_enabled' => '1', 'alert_mail_to_critical' => 'soc@example.gov.in, bad-address',
                     'alert_mail_to_high' => 'soc@example.gov.in', 'alert_mail_to_warning' => 'admin@example.gov.in',
                     'alert_mail_quiet' => '22:00-07:00', 'alert_mail_language' => 'both', 'alert_mail_resolved' => '1'] as $k => $v) {
            SystemSetting::create(['key' => $k, 'value' => $v]);
        }
    }

    private function alert(string $sev, string $key, string $title): FirewallAlert
    {
        return FirewallAlert::create(['firewall_id' => $this->fw->id, 'rule_key' => $key, 'severity' => $sev, 'category' => 'ids',
            'title' => $title, 'detail' => 'detail <b>x</b>', 'advice' => 'check it', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    public function test_critical_at_once_high_grouped_and_never_twice(): void
    {
        $this->alert('critical', 'offline', 'Firewall not answering');
        $this->alert('high', 'ids1', 'IDS: 8 high alerts');
        $this->alert('high', 'logins', '30 failed logins');
        $this->alert('warning', 'sig', 'Signatures 9 days old');

        (new DurgAlertMailer(Carbon::parse('2026-12-02 10:00')))->runImmediate();
        Mail::assertSent(AlertMail::class, 2);
        Mail::assertSent(AlertMail::class, fn ($m) => $m->kind === 'critical' && $m->hasTo('soc@example.gov.in') && ! $m->hasTo('bad-address'));
        Mail::assertSent(AlertMail::class, fn ($m) => $m->kind === 'high' && count($m->items) === 2);

        (new DurgAlertMailer(Carbon::parse('2026-12-02 10:05')))->runImmediate();
        Mail::assertSent(AlertMail::class, 2);   // nothing new
        $this->assertSame(1, FirewallAlert::whereNull('mailed_at')->count());   // the warning waits for the digest
    }

    public function test_quiet_hours_hold_high_but_not_critical(): void
    {
        $this->alert('critical', 'offline', 'Firewall not answering');
        $this->alert('high', 'ids1', 'IDS: 8 high alerts');
        (new DurgAlertMailer(Carbon::parse('2026-12-02 23:30')))->runImmediate();
        Mail::assertSent(AlertMail::class, 1);
        Mail::assertSent(AlertMail::class, fn ($m) => $m->kind === 'critical');
        $this->assertNull(FirewallAlert::where('severity', 'high')->first()->mailed_at);
    }

    public function test_daily_digest_and_resolved_mail(): void
    {
        $w = $this->alert('warning', 'sig', 'Signatures 9 days old');
        $c = $this->alert('critical', 'offline', 'Firewall not answering');
        $m = new DurgAlertMailer(Carbon::parse('2026-12-02 08:00'));
        $m->runDigest();
        Mail::assertSent(AlertMail::class, fn ($x) => $x->kind === 'digest' && $x->hasTo('admin@example.gov.in'));
        $m->runImmediate();
        $c->update(['resolved_at' => now()]);
        (new DurgAlertMailer(Carbon::parse('2026-12-02 08:10')))->runImmediate();
        Mail::assertSent(AlertMail::class, fn ($x) => $x->kind === 'resolved' && count($x->items) === 1);
        $this->assertNotNull($c->fresh()->resolved_mailed_at);
        $this->assertNotNull($w->fresh()->mailed_at);
    }

    public function test_nothing_when_delivery_is_off(): void
    {
        SystemSetting::where('key', 'mail_driver')->update(['value' => 'log']);
        $this->alert('critical', 'offline', 'Firewall not answering');
        (new DurgAlertMailer)->runImmediate();
        Mail::assertNothingSent();
    }

    public function test_mail_renders_escaped_in_both_languages(): void
    {
        $html = (new AlertMail('critical', [['severity' => 'critical', 'title' => '<script>x</script>', 'detail' => 'd', 'advice' => 'a',
            'unit' => 'Pune-02', 'company' => 'W', 'first_seen' => '02 Dec 2026 05:10', 'url' => 'https://cms/x']], 'both'))->render();
        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('गंभीर अलर्ट', $html);
        $this->assertStringContainsString('Critical alert', $html);
    }

    public function test_quiet_window_parsing(): void
    {
        $this->assertTrue(DurgAlertMailer::inQuiet('22:00-07:00', Carbon::parse('2026-12-02 06:59')));
        $this->assertFalse(DurgAlertMailer::inQuiet('22:00-07:00', Carbon::parse('2026-12-02 07:00')));
        $this->assertTrue(DurgAlertMailer::inQuiet('13:00-14:00', Carbon::parse('2026-12-02 13:30')));
        $this->assertFalse(DurgAlertMailer::inQuiet('', Carbon::parse('2026-12-02 13:30')));
    }
}
