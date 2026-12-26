<?php

namespace Tests\Feature;

use App\Jobs\CollectSecuritySummaryJob;
use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallConfigBackup;
use App\Models\FirewallSummary;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\DurgAlertRules;
use App\Services\DurgSecurityCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * DURG-CMS 2.9.0: fleet dashboard - security summary, alert rules, acknowledgement, tenant scope.
 */
class FleetDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function fw(Company $c, string $name, string $ip): Firewall
    {
        return Firewall::create(['name' => $name, 'netgate_id' => strtolower($name), 'url' => "https://{$ip}",
            'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c->id]);
    }

    private function summary(array $over = []): array
    {
        return array_replace_recursive([
            'schema' => 1, 'generated' => '2026-11-29T00:00:00+00:00', 'product_version' => '4.0.21', 'uptime_s' => 3600,
            'ids' => ['enabled' => true, 'mode' => 'ips', 'running' => true, 'rules_date' => '2026-11-28', 'rules_age_days' => 1,
                'rules_version' => '11344', 'alerts_24h' => ['total' => 7, 'high' => 1, 'medium' => 5, 'low' => 1, 'blocked' => 5],
                'alerts_by_hour' => array_merge(array_fill(0, 23, 0), [7]),
                'top_signatures' => [['sid' => '2009582', 'count' => 5, 'signature' => 'ET SCAN Nmap SYN scan', 'severity' => 2],
                    ['sid' => '2019401', 'count' => 1, 'signature' => 'ET WEB_SERVER SQL injection <script>', 'severity' => 1]],
                'top_sources' => [['ip' => '10.24.3.17', 'count' => 150], ['ip' => 'not-an-ip', 'count' => 9]]],
            'av' => ['clamav_enabled' => true, 'clamav_running' => true, 'cicap_enabled' => true, 'cicap_running' => true,
                'db_date' => '2026-10-19', 'db_age_days' => 41, 'daily_version' => 27412, 'detections_24h' => 2,
                'top_detections' => [['name' => 'Eicar-Test-Signature', 'count' => 2]]],
            'integrity' => ['baseline' => true, 'baseline_date' => null, 'last_check' => '2026-11-29T02:00:00+00:00', 'result' => 'changed',
                'changed_count' => 2, 'changed' => ['changed: /usr/local/etc/rc.d/sshd', 'extra: /usr/local/bin/nc.bak']],
            'logins' => ['failed_24h' => 25, 'gui' => 20, 'ssh' => 5, 'console' => 0, 'top_sources' => [['ip' => '10.9.0.44', 'count' => 20]]],
            'cert' => ['gui_expires' => '2026-12-05T00:00:00+00:00', 'gui_days_left' => 6],
            'disk' => [['mount' => '/', 'used_pct' => 85, 'size_mb' => 19572]],
            'pf' => ['states' => 244, 'blocked_packets' => 6954],
            'secret' => 'must not be kept',
        ], $over);
    }

    public function test_collector_reads_and_normalizes_the_summary(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']), 'FW-1', '192.0.2.1');
        Http::fake(['https://192.0.2.1/api/durgcms/status/summary' => Http::response($this->summary())]);

        $r = (new DurgSecurityCollector())->collect($fw);

        $this->assertSame('summary', $r['source']);
        $this->assertArrayNotHasKey('secret', $r['data']);
        $this->assertSame(7, $r['data']['ids']['alerts_24h']['total']);
        $this->assertCount(1, $r['data']['ids']['top_sources'], 'an invalid IP is dropped');
        $this->assertSame('ips', $r['data']['ids']['mode']);
        $this->assertSame(41, $r['data']['av']['db_age_days']);
    }

    public function test_collector_falls_back_to_the_ids_api_on_older_units(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']), 'FW-1', '192.0.2.1');
        $ts = now()->subMinutes(30)->toIso8601String();
        Http::fake([
            'https://192.0.2.1/api/durgcms/status/summary' => Http::response(['errorMessage' => 'Endpoint not found'], 404),
            'https://192.0.2.1/api/ids/service/status' => Http::response(['status' => 'running']),
            'https://192.0.2.1/api/ids/settings/get' => Http::response(['ids' => ['general' => ['enabled' => '1',
                'mode' => ['pcap' => ['value' => 'IDS', 'selected' => 0], 'netmap' => ['value' => 'IPS', 'selected' => 1]]]]]),
            'https://192.0.2.1/api/ids/service/queryAlerts*' => Http::response(['rows' => [
                ['timestamp' => $ts, 'src_ip' => '10.1.1.1', 'alert' => 'ET SCAN', 'alert_sid' => 1, 'alert_action' => 'blocked', 'alert_severity' => 2],
                ['timestamp' => now()->subDays(3)->toIso8601String(), 'src_ip' => '10.1.1.2', 'alert' => 'OLD', 'alert_sid' => 2, 'alert_severity' => 1],
            ]]),
        ]);

        $r = (new DurgSecurityCollector())->collect($fw);

        $this->assertSame('ids-api', $r['source']);
        $this->assertSame(DurgSecurityCollector::NEEDS, $r['error']);
        $this->assertSame(1, $r['data']['ids']['alerts_24h']['total']);
        $this->assertSame(1, $r['data']['ids']['alerts_24h']['blocked']);
        $this->assertArrayNotHasKey('av', $r['data']);
        $this->assertTrue($r['data']['ids']['enabled']);
        $this->assertSame('ips', $r['data']['ids']['mode']);
    }

    public function test_collector_reports_an_unreachable_unit(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']), 'FW-1', '192.0.2.1');
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $r = (new DurgSecurityCollector())->collect($fw);

        $this->assertSame('none', $r['source']);
        $this->assertFalse($r['reachable']);
    }

    public function test_rules_raise_alerts_from_the_summary(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']), 'FW-1', '192.0.2.1');
        $sum = FirewallSummary::create(['firewall_id' => $fw->id, 'source' => 'summary', 'data' => DurgSecurityCollector::normalize($this->summary())]);
        $status = ['online' => true, 'data' => ['product_version' => '4.0.20', 'gateways' => [['name' => 'WAN2_GW', 'status' => 'down', 'loss' => '100 %']]]];
        $bk = FirewallConfigBackup::create(['firewall_id' => $fw->id, 'status' => 'failed', 'error_message' => 'API timeout']);

        $res = (new DurgAlertRules())->evaluate($fw, $status, $sum, '4.0.21', $bk);
        $by = collect($res['alerts'])->keyBy('key');

        $this->assertSame('critical', $by['integrity']['sev']);
        $this->assertSame(2, $by['integrity']['count']);
        $this->assertSame('high', $by['ids_high']['sev']);
        $this->assertSame('high', $by['ids_src:10.24.3.17']['sev']);
        $this->assertSame('high', $by['av_db']['sev']);
        $this->assertSame('warning', $by['av_detect']['sev']);
        $this->assertSame('high', $by['logins']['sev']);
        $this->assertSame('high', $by['cert']['sev']);
        $this->assertSame('warning', $by['disk:/']['sev']);
        $this->assertSame('high', $by['gw:WAN2_GW']['sev']);
        $this->assertSame('warning', $by['firmware']['sev']);
        $this->assertSame('warning', $by['backup']['sev']);
        $this->assertArrayNotHasKey('ids_rules', $by->all());
    }

    public function test_offline_unit_raises_one_alert_and_keeps_the_others(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']), 'FW-1', '192.0.2.1');
        $rules = new DurgAlertRules();
        $sum = FirewallSummary::create(['firewall_id' => $fw->id, 'source' => 'summary', 'data' => DurgSecurityCollector::normalize($this->summary())]);
        $rules->sync($fw, $rules->evaluate($fw, ['online' => true, 'data' => []], $sum, null, null));
        $this->assertTrue(FirewallAlert::where('rule_key', 'integrity')->whereNull('resolved_at')->exists());

        // offline for 5 minutes: no alert yet; for 20 minutes: "Unit offline", the integrity alert stays open
        $sum->update(['offline_since' => now()->subMinutes(5)]);
        $this->assertSame([], $rules->evaluate($fw, ['online' => false], $sum, null, null)['alerts']);
        $sum->update(['offline_since' => now()->subMinutes(20)]);
        $rules->sync($fw, $rules->evaluate($fw, ['online' => false, 'error' => 'timeout'], $sum, null, null));
        $this->assertTrue(FirewallAlert::where('rule_key', 'offline')->whereNull('resolved_at')->exists());
        $this->assertTrue(FirewallAlert::where('rule_key', 'integrity')->whereNull('resolved_at')->exists());

        // back online with a clean check: both resolve
        $sum->update(['offline_since' => null, 'data' => DurgSecurityCollector::normalize($this->summary(['integrity' => ['result' => 'clean', 'changed_count' => 0, 'changed' => []]]))]);
        $rules->sync($fw, $rules->evaluate($fw, ['online' => true, 'data' => []], $sum, null, null));
        $this->assertNotNull(FirewallAlert::where('rule_key', 'offline')->first()->resolved_at);
        $this->assertNotNull(FirewallAlert::where('rule_key', 'integrity')->first()->resolved_at);
    }

    public function test_a_worse_severity_clears_the_acknowledgement(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']), 'FW-1', '192.0.2.1');
        $rules = new DurgAlertRules();
        $warn = ['alerts' => [['key' => 'cert', 'sev' => 'warning', 'cat' => 'cert', 'title' => 'x', 'detail' => null, 'evidence' => [], 'advice' => null, 'count' => 1]], 'categories' => ['cert']];
        $rules->sync($fw, $warn);
        FirewallAlert::first()->update(['acknowledged_at' => now(), 'ack_comment' => 'known']);
        $rules->sync($fw, $warn);
        $this->assertNotNull(FirewallAlert::first()->acknowledged_at);
        $warn['alerts'][0]['sev'] = 'critical';
        $rules->sync($fw, $warn);
        $this->assertNull(FirewallAlert::first()->acknowledged_at);
        $this->assertSame(1, FirewallAlert::count());
    }

    public function test_job_collects_and_syncs(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']), 'FW-1', '192.0.2.1');
        Cache::put('firewall_status_' . $fw->id, ['online' => true, 'data' => ['product_version' => '4.0.21']], now()->addHour());
        SystemSetting::updateOrCreate(['key' => 'durg_baseline_release'], ['value' => '4.0.21']);
        Http::fake(['https://192.0.2.1/api/durgcms/status/summary' => Http::response($this->summary())]);

        CollectSecuritySummaryJob::dispatchSync($fw);

        $this->assertSame('summary', $fw->securitySummary()->first()->source);
        $this->assertTrue(FirewallAlert::where('firewall_id', $fw->id)->where('rule_key', 'integrity')->exists());
        $this->assertFalse(FirewallAlert::where('rule_key', 'firmware')->exists());
    }

    public function test_dashboard_scope_and_acknowledgement(): void
    {
        $a = Company::create(['name' => 'Tenant A']);
        $b = Company::create(['name' => 'Tenant B']);
        $fa = $this->fw($a, 'FW-A', '192.0.2.1');
        $fb = $this->fw($b, 'FW-B', '192.0.2.2');
        $mk = fn ($fw, $t) => FirewallAlert::create(['firewall_id' => $fw->id, 'rule_key' => 'integrity', 'severity' => 'critical',
            'category' => 'integrity', 'title' => $t, 'first_seen_at' => now(), 'last_seen_at' => now()]);
        $alA = $mk($fa, 'Alert of tenant A');
        $alB = $mk($fb, 'Alert of tenant B');
        $admin = User::create(['name' => 'G', 'email' => 'g@example.test', 'password' => 'password-for-test', 'role' => 'admin']);
        $userA = User::create(['name' => 'UA', 'email' => 'ua@example.test', 'password' => 'password-for-test', 'role' => 'user', 'company_id' => $a->id]);
        $roA = User::create(['name' => 'RA', 'email' => 'ra@example.test', 'password' => 'password-for-test', 'role' => 'readonly', 'company_id' => $a->id]);

        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Alert of tenant A')->assertSee('Alert of tenant B')->assertSee('Fleet overview');
        $this->actingAs($admin)->get('/dashboard?company=' . $a->id)->assertOk()->assertSee('Alert of tenant A')->assertDontSee('Alert of tenant B');
        $this->actingAs($userA)->get('/dashboard')->assertOk()->assertSee('Alert of tenant A')->assertDontSee('Alert of tenant B');
        $this->actingAs($userA)->get('/dashboard?company=' . $b->id)->assertOk()->assertDontSee('Alert of tenant B');

        $this->actingAs($roA)->postJson("/alerts/{$alA->id}/acknowledge", ['comment' => 'x'])->assertStatus(403);
        $this->actingAs($userA)->postJson("/alerts/{$alB->id}/acknowledge", ['comment' => 'x'])->assertStatus(404);
        $this->assertNull($alB->fresh()->acknowledged_at);

        $this->actingAs($userA)->postJson("/alerts/{$alA->id}/acknowledge", ['comment' => "planned test\x07"])
            ->assertOk()->assertJson(['ok' => true, 'acknowledged' => true, 'ack_comment' => 'planned test']);
        $this->assertSame($userA->id, $alA->fresh()->acknowledged_by);
        $this->actingAs($userA)->postJson("/alerts/{$alA->id}/acknowledge", ['undo' => true])->assertOk()->assertJson(['acknowledged' => false]);
        $this->assertNull($alA->fresh()->acknowledged_at);
    }
}
