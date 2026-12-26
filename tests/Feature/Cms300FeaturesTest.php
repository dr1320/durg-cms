<?php

namespace Tests\Feature;

use App\Jobs\CollectSecuritySummaryJob;
use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallDailyStat;
use App\Models\FirewallSummary;
use App\Models\User;
use App\Services\DurgAlertRules;
use App\Services\DurgFwApiService;
use App\Services\DurgReportBuilder;
use App\Services\DurgSecurityCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * DURG-CMS 3.0.0: details on every list, application control, AI findings, daily history, reports.
 */
class Cms300FeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function fw(Company $c, string $name = 'FW-1', string $ip = '192.0.2.1'): Firewall
    {
        return Firewall::create(['name' => $name, 'netgate_id' => strtolower($name), 'url' => "https://{$ip}",
            'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c->id]);
    }

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password-for-test', 'role' => 'admin']);
    }

    private function summary(): array
    {
        return ['schema' => 1, 'product_version' => '4.0.22',
            'ids' => ['enabled' => true, 'mode' => 'ids', 'running' => true, 'alerts_24h' => ['total' => 12, 'high' => 2, 'medium' => 5, 'low' => 5, 'blocked' => 0],
                'top_signatures' => [['sid' => '2024364', 'signature' => 'ET SCAN Nmap', 'count' => 12, 'severity' => 1]],
                'top_sources' => [['ip' => '10.0.0.77', 'count' => 12]]],
            'apps' => ['total' => 40, 'blocked' => 3, 'top' => [['app' => 'YouTube', 'category' => 'streaming', 'count' => 30, 'blocked' => 3], ['app' => '=cmd', 'category' => 'x', 'count' => 1, 'blocked' => 0]],
                'by_category' => ['streaming' => 30, 'BAD KEY' => 1]],
            'ai' => ['installed' => true, 'enabled' => true, 'llm' => true, 'pending' => 2, 'active_blocks' => 0,
                'top' => [['severity' => 'high', 'title' => 'Beaconing from 10.0.0.9'], ['severity' => 'medium', 'title' => 'New JA4']]],
            'components' => ['ids' => 'standard', 'apps' => '1', 'av' => '0', 'ai' => 'llm', 'evil' => 'x'],
            'av' => ['detections_24h' => 1, 'top_detections' => [['name' => 'Eicar', 'count' => 1]]],
            'logins' => ['failed_24h' => 3, 'top_sources' => []]];
    }

    public function test_ids_alert_rows_are_normalized_from_flat_and_nested_records(): void
    {
        $flat = DurgFwApiService::normalizeIdsAlert(['timestamp' => '2026-11-29T10:00:00', 'src_ip' => '10.0.0.77', 'src_port' => 5,
            'dest_ip' => '10.0.0.1', 'dest_port' => 80, 'proto' => 'TCP', 'alert' => 'DURG-FW APP streaming: YouTube (TLS youtube.com)',
            'alert_sid' => 1960001, 'alert_severity' => 3, 'alert_action' => 'allowed']);
        $this->assertSame('1960001', $flat['sid']);
        $this->assertSame('low', $flat['severity_label']);
        $this->assertSame(['category' => 'streaming', 'name' => 'YouTube'], $flat['application']);
        $nested = DurgFwApiService::normalizeIdsAlert(['timestamp' => 't', 'alert' => ['signature' => 'ET SCAN Nmap', 'signature_id' => 7, 'severity' => 1, 'action' => 'blocked']]);
        $this->assertSame('high', $nested['severity_label']);
        $this->assertSame('blocked', $nested['action']);
        $this->assertNull($nested['application']);
    }

    public function test_ids_page_lists_alerts_with_details_and_applications(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']));
        Http::fake([
            'https://192.0.2.1/api/ids/service/status' => Http::response(['status' => 'running']),
            'https://192.0.2.1/api/ids/settings/get' => Http::response(['ids' => ['general' => ['enabled' => '1']]]),
            'https://192.0.2.1/api/ids/service/queryAlerts*' => Http::response(['total' => 1, 'rowCount' => 1, 'rows' => [
                ['timestamp' => '2026-11-29T10:00:00', 'src_ip' => '10.0.0.77', 'alert' => 'ET SCAN Possible Nmap <b>x</b>', 'alert_sid' => 2024364, 'alert_severity' => 1]]]),
            'https://192.0.2.1/api/ids/settings/listRulesets' => Http::response(['rows' => []]),
            'https://192.0.2.1/api/ids/settings/searchUserRule*' => Http::response(['rows' => []]),
            'https://192.0.2.1/api/ids/settings/searchInstalledRules' => Http::response(['rows' => [
                ['sid' => 1960001, 'msg' => 'DURG-FW APP streaming: YouTube (TLS youtube.com)', 'action' => 'alert', 'enabled' => '1'],
                ['sid' => 1960002, 'msg' => 'DURG-FW APP streaming: YouTube (QUIC youtube.com)', 'action' => 'drop', 'enabled' => '1'],
                ['sid' => 1960101, 'msg' => 'DURG-FW APP messaging: Telegram (DNS telegram.org)', 'action' => 'alert', 'enabled' => '0']]]),
        ]);
        $r = $this->actingAs($this->admin())->get("/firewall/{$fw->netgate_id}/services/ids");
        $r->assertOk()->assertSee('Live Alerts (1)')->assertSee('Applications (2)')->assertSee('$store.details.show', false);
        $r->assertDontSee('<b>x</b>', false);                   // signature text is escaped
        $html = $r->getContent();
        $this->assertStringContainsString('YouTube', $html);
        $this->assertMatchesRegularExpression('/Telegram.*?>off</s', $html);
        $this->assertMatchesRegularExpression('/YouTube.*?>mixed</s', $html);
    }

    public function test_application_mode_sets_every_rule_of_the_app_and_applies(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']));
        Http::fake([
            'https://192.0.2.1/api/ids/settings/searchInstalledRules' => Http::response(['rows' => [
                ['sid' => 1960001, 'msg' => 'DURG-FW APP streaming: YouTube (TLS youtube.com)', 'action' => 'alert', 'enabled' => '1'],
                ['sid' => 1960002, 'msg' => 'DURG-FW APP streaming: YouTube (QUIC youtube.com)', 'action' => 'alert', 'enabled' => '1']]]),
            'https://192.0.2.1/api/ids/settings/setRule/*' => Http::response(['result' => 'saved']),
            'https://192.0.2.1/api/ids/service/reloadRules' => Http::response(['status' => 'OK']),
            'https://192.0.2.1/api/ids/service/reconfigure' => Http::response(['status' => 'OK']),
            'https://192.0.2.1/api/ids/settings/get' => Http::response(['ids' => ['general' => ['mode' => ['pcap' => ['selected' => 1]]]]]),
        ]);
        $this->actingAs($this->admin())->post("/firewall/{$fw->netgate_id}/services/ids/applications", ['app' => 'YouTube', 'mode' => 'block'])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'YouTube: block (2 rules)') && str_contains($m, 'IPS'));
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/setRule/1960002') && $req['action'] === 'drop' && $req['enabled'] === '1');
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/ids/service/reloadRules') && $req->method() === 'POST');
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/ids/service/reconfigure'));
        $ro = User::create(['name' => 'RO', 'email' => 'ro@example.test', 'password' => 'password-for-test', 'role' => 'readonly', 'company_id' => $fw->company_id]);
        $this->actingAs($ro)->post("/firewall/{$fw->netgate_id}/services/ids/applications", ['app' => 'YouTube', 'mode' => 'off'])->assertStatus(403);
    }

    public function test_summary_extensions_are_normalized_and_ai_findings_raise_an_alert(): void
    {
        $n = DurgSecurityCollector::normalize($this->summary());
        $this->assertSame(40, $n['apps']['total']);
        $this->assertArrayNotHasKey('BAD KEY', $n['apps']['by_category']);
        $this->assertSame('=cmd', $n['apps']['top'][1]['app']);
        $this->assertSame(['ids' => 'standard', 'apps' => '1', 'av' => '0', 'ai' => 'llm'], $n['components']);
        $this->assertSame(2, $n['ai']['pending']);

        $fw = $this->fw(Company::create(['name' => 'A']));
        $sum = FirewallSummary::create(['firewall_id' => $fw->id, 'source' => 'summary', 'data' => $n]);
        $res = (new DurgAlertRules())->evaluate($fw, ['online' => true, 'data' => []], $sum, null, null);
        $ai = collect($res['alerts'])->firstWhere('key', 'ai_findings');
        $this->assertSame('high', $ai['sev']);
        $this->assertContains('ai', $res['categories']);
    }

    public function test_job_records_the_day_and_offline_minutes(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']));
        Cache::put('firewall_status_' . $fw->id, ['online' => true, 'data' => ['product_version' => '4.0.22']], now()->addHour());
        Http::fake(['https://192.0.2.1/api/durgcms/status/summary' => Http::response($this->summary())]);
        CollectSecuritySummaryJob::dispatchSync($fw);
        $d = FirewallDailyStat::where('firewall_id', $fw->id)->first();
        $this->assertSame(12, $d->ids_total);
        $this->assertSame(40, $d->apps_total);
        $this->assertSame('YouTube', $d->top['apps'][0]['app']);
        Cache::put('firewall_status_' . $fw->id, ['online' => false], now()->addHour());
        CollectSecuritySummaryJob::dispatchSync($fw);
        $this->assertSame(5, $d->fresh()->offline_minutes);
        $this->assertSame(12, $d->fresh()->ids_total, 'an offline run keeps the figures');
    }

    public function test_reports_screen_pdf_csv_and_tenant_scope(): void
    {
        $a = Company::create(['name' => 'Tenant A']);
        $b = Company::create(['name' => 'Tenant B']);
        $fa = $this->fw($a, 'FW-A', '192.0.2.1');
        $fb = $this->fw($b, 'FW-B', '192.0.2.2');
        FirewallDailyStat::create(['firewall_id' => $fa->id, 'day' => now()->toDateString(), 'ids_total' => 9, 'apps_total' => 4,
            'top' => ['apps' => [['app' => '=HYPERLINK("x")', 'category' => 'social', 'count' => 4]], 'signatures' => [], 'sources' => [], 'av' => [], 'logins' => []]]);
        FirewallAlert::create(['firewall_id' => $fa->id, 'rule_key' => 'integrity', 'severity' => 'critical', 'category' => 'integrity',
            'title' => 'Alert of tenant A', 'first_seen_at' => now()->subDay(), 'last_seen_at' => now(), 'ack_comment' => 'planned']);
        FirewallAlert::create(['firewall_id' => $fb->id, 'rule_key' => 'integrity', 'severity' => 'critical', 'category' => 'integrity',
            'title' => 'Alert of tenant B', 'first_seen_at' => now()->subDay(), 'last_seen_at' => now()]);
        $admin = $this->admin();
        $userA = User::create(['name' => 'UA', 'email' => 'ua@example.test', 'password' => 'password-for-test', 'role' => 'user', 'company_id' => $a->id]);

        $this->actingAs($admin)->get('/reports?days=7')->assertOk()->assertSee('Alert of tenant A')->assertSee('Alert of tenant B');
        $this->actingAs($userA)->get('/reports?days=7')->assertOk()->assertSee('Alert of tenant A')->assertDontSee('Alert of tenant B');
        $this->actingAs($userA)->get("/firewall/{$fb->netgate_id}/report")->assertStatus(403);
        $this->actingAs($userA)->get("/firewall/{$fa->netgate_id}/report?days=30")->assertOk()->assertSee('Security report: FW-A');

        $pdf = $this->actingAs($admin)->get("/firewall/{$fa->netgate_id}/report?format=pdf");
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $csv = $this->actingAs($admin)->get('/reports?days=7&format=csv');
        $csv->assertOk();
        $body = $csv->getContent();
        $this->assertStringContainsString('"\'=HYPERLINK(""x"")"', $body, 'formulas are neutralised');
        $this->assertStringContainsString('Alert of tenant A', $body);
    }

    public function test_firewall_alerts_page_and_tenant_scope(): void
    {
        $a = Company::create(['name' => 'Tenant A']);
        $b = Company::create(['name' => 'Tenant B']);
        $fa = $this->fw($a, 'FW-A', '192.0.2.1');
        $fb = $this->fw($b, 'FW-B', '192.0.2.2');
        FirewallAlert::create(['firewall_id' => $fa->id, 'rule_key' => 'logins', 'severity' => 'high', 'category' => 'access',
            'title' => 'Failed logins <script>', 'evidence' => ['10.0.0.1: 20'], 'first_seen_at' => now(), 'last_seen_at' => now()]);
        FirewallAlert::create(['firewall_id' => $fa->id, 'rule_key' => 'gw:X', 'severity' => 'high', 'category' => 'health',
            'title' => 'Old gateway alert', 'first_seen_at' => now()->subDay(), 'last_seen_at' => now()->subDay(), 'resolved_at' => now()->subHours(20)]);
        $userA = User::create(['name' => 'UA', 'email' => 'ua@example.test', 'password' => 'password-for-test', 'role' => 'user', 'company_id' => $a->id]);
        $r = $this->actingAs($userA)->get("/firewall/{$fa->netgate_id}/alerts");
        $r->assertOk()->assertSee('Failed logins &lt;script&gt;', false)->assertDontSee('Old gateway alert');
        $this->actingAs($userA)->get("/firewall/{$fa->netgate_id}/alerts?state=resolved")->assertOk()->assertSee('Old gateway alert');
        $this->actingAs($userA)->get("/firewall/{$fb->netgate_id}/alerts")->assertStatus(403);
    }
}
