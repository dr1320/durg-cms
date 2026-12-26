<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallDailyStat;
use App\Models\FirewallSummary;
use App\Models\User;
use App\Services\DurgHome;
use App\Services\DurgSecurityCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/* DURG-CMS 3.1: home page and the new fleet dashboard sections */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->admin = User::create(['name' => 'Ramesh', 'email' => 'g@example.test', 'password' => 'password-for-test', 'role' => 'admin']);
    }

    private function unit(Company $c, string $name, array $sum, bool $online = true): Firewall
    {
        $fw = Firewall::create(['name' => $name, 'netgate_id' => strtolower($name), 'url' => 'https://192.0.2.1',
            'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c->id]);
        FirewallSummary::create(['firewall_id' => $fw->id, 'source' => 'summary', 'data' => DurgSecurityCollector::normalize($sum)]);
        Cache::put('firewall_status_' . $fw->id, ['online' => $online, 'data' => ['product_version' => '4.0.25']], now()->addHour());

        return $fw;
    }

    private function sum(string $src, int $sigAge): array
    {
        return ['schema' => 2, 'generated' => now()->toIso8601String(), 'product_version' => '4.0.25',
            'ids' => ['enabled' => true, 'mode' => 'ips', 'running' => true, 'rules_age_days' => $sigAge,
                'alerts_24h' => ['total' => 9, 'high' => 1, 'medium' => 8, 'low' => 0, 'blocked' => 6],
                'top_sources' => [['ip' => $src, 'count' => 9]]],
            'logins' => ['failed_24h' => 3, 'top_sources' => [['ip' => '203.0.113.77', 'count' => 3]]],
            'integrity' => ['result' => 'clean'], 'cert' => ['gui_days_left' => 200],
            'ai' => ['installed' => true, 'enabled' => true, 'model' => 'phi-3.5-mini-instruct-q4_k_m', 'pending' => 2,
                'accuracy' => ['passed' => 97, 'total' => 103]]];
    }

    public function test_home_page_shows_posture_briefing_sites_and_risks(): void
    {
        $west = Company::create(['name' => 'Western Region']);
        $south = Company::create(['name' => 'Southern Region']);
        $a = $this->unit($west, 'Pune-01', $this->sum('203.0.113.77', 1));
        $this->unit($west, 'Pune-02', $this->sum('198.51.100.9', 12), false);
        $this->unit($south, 'Kochi-01', $this->sum('203.0.113.77', 2));
        FirewallAlert::create(['firewall_id' => $a->id, 'rule_key' => 'ids1', 'severity' => 'critical', 'category' => 'ids',
            'title' => 'Malware download <blocked>', 'advice' => 'Check the client', 'first_seen_at' => now()->subHour(), 'last_seen_at' => now()]);
        FirewallDailyStat::create(['firewall_id' => $a->id, 'day' => now()->subDay()->toDateString(), 'ids_total' => 40, 'ids_blocked' => 30, 'samples' => 288]);

        $r = $this->actingAs($this->admin)->get('/home');
        $r->assertOk()
            ->assertSee('Security posture')
            ->assertSee('Pune-02 is offline')
            ->assertSee('The address 203.0.113.77 appears at 3 units')
            ->assertSee('Malware download &lt;blocked&gt;', false)
            ->assertDontSee('Malware download <blocked>', false)
            ->assertSee('Western Region')
            ->assertSee('Southern Region')
            ->assertSee('1 unit has IDS or antivirus signatures older than 7 days.');

        $h = app(DurgHome::class)->build($this->admin);
        $this->assertSame('offline', $h['sites'][0]['worst']);   // worst site first
        $this->assertLessThan(100, $h['posture']['score']);
        $this->assertSame('1 critical alert open', $h['posture']['reasons'][0]['text']);

        $d = $this->actingAs($this->admin)->get('/dashboard');
        $d->assertOk()->assertSee('Threats · last 7 days')->assertSee('Seen at several units')->assertSee('Compliance by unit')
            ->assertSee('language model (3)', false)->assertSee('94 %');
    }

    public function test_posture_is_100_without_issues_and_null_without_units(): void
    {
        $this->assertNull(DurgHome::posture(['total' => 0])['score']);
        $f = ['total' => 2, 'offline' => 0, 'counts' => ['critical' => 0, 'high' => 0],
            'compliance' => ['fw' => [2, 2], 'integrity' => [2, 2], 'backup' => [2, 2], 'cert' => [0, 0], 'ids' => [2, 2], 'sig' => [2, 2]]];
        $this->assertSame(100, DurgHome::posture($f)['score']);
        $f['counts']['critical'] = 9;
        $this->assertSame(60, DurgHome::posture($f)['score']);   // critical deduction capped at 40
    }

    public function test_sign_in_lands_on_home(): void
    {
        $this->post('/login', ['email' => 'g@example.test', 'password' => 'password-for-test'])->assertRedirect('/home');
    }
}
