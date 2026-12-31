<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallIpBlock;
use App\Models\User;
use App\Services\DurgIpBlocker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * DURG-CMS 3.2: time-limited IP block from an alert - candidates, guards, unit calls, expiry, access.
 */
class IpBlockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32)), 'app.url' => 'https://192.0.2.200']);
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function fw(Company $c, string $tier = 'manage'): Firewall
    {
        return Firewall::create(['name' => 'FW-1', 'netgate_id' => 'fw-1', 'url' => 'https://192.0.2.1',
            'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c->id, 'durg_tier' => $tier]);
    }

    private function alert(Firewall $fw, string $key = 'ids_src:10.24.3.17', array $evidence = []): FirewallAlert
    {
        return FirewallAlert::create(['firewall_id' => $fw->id, 'rule_key' => $key, 'severity' => 'high', 'category' => 'ids',
            'title' => 't', 'evidence' => $evidence, 'count' => 150, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    private function user(string $role, ?Company $c = null): User
    {
        return User::factory()->create(['role' => $role, 'company_id' => $c?->id]);
    }

    private bool $aliasExists = false;
    private bool $ruleExists = false;
    private bool $down = false;

    /** a fake unit whose state the test changes between calls (Http::fake stubs cannot be replaced) */
    private function fakeUnit(bool $aliasExists = false, bool $ruleExists = false): void
    {
        $this->aliasExists = $aliasExists;
        $this->ruleExists = $ruleExists;
        static $faked = [];
        if (isset($faked[spl_object_id($this)])) {
            return;
        }
        $faked[spl_object_id($this)] = true;
        Http::fake(function (Request $r) {
            if ($this->down) {
                return Http::response('down', 503);
            }
            $p = parse_url($r->url(), PHP_URL_PATH);
            return match ($p) {
                '/api/firewall/alias/searchItem' => Http::response(['rows' => $this->aliasExists
                    ? [['uuid' => 'a-1', 'name' => DurgIpBlocker::ALIAS]] : []]),
                '/api/firewall/alias/addItem' => Http::response(['result' => 'saved', 'uuid' => 'a-1']),
                '/api/firewall/alias/setItem/a-1' => Http::response(['result' => 'saved']),
                '/api/firewall/alias/reconfigure', '/api/firewall/filter/apply' => Http::response(['status' => 'ok']),
                '/api/firewall/filter/searchRule' => Http::response(['rows' => $this->ruleExists
                    ? [['uuid' => 'r-1', 'description' => DurgIpBlocker::RULE_DESCR]] : []]),
                '/api/firewall/filter/addRule' => Http::response(['result' => 'saved', 'uuid' => 'r-1']),
                default => Http::response('unexpected ' . $p, 500),
            };
        });
    }

    public function test_candidates_come_only_from_the_alert(): void
    {
        $fw = $this->fw(Company::create(['name' => 'A']));
        $this->assertSame(['10.24.3.17'], DurgIpBlocker::candidates($this->alert($fw)));
        $this->assertSame(['10.9.0.44', '2001:db8::7'], DurgIpBlocker::candidates(
            $this->alert($fw, 'logins', ['10.9.0.44: 20', '2001:db8::7: 3', 'not-an-ip: 4', '<script>: 1'])));
        $this->assertSame([], DurgIpBlocker::candidates($this->alert($fw, 'ids_high', ['10.1.1.1: 5'])));
    }

    public function test_never_blocks_own_reserved_or_listed_addresses(): void
    {
        config(['durg-security.ip_block.never' => ['10.50.0.0/16']]);
        $fw = $this->fw(Company::create(['name' => 'A']));
        $b = new DurgIpBlocker();
        $this->assertNotNull($b->refusal($fw, '192.0.2.200'), 'DURG-CMS itself');
        $this->assertNotNull($b->refusal($fw, '192.0.2.1'), 'the unit');
        $this->assertNotNull($b->refusal($fw, '127.0.0.1'));
        $this->assertNotNull($b->refusal($fw, '224.0.0.5'));
        $this->assertNotNull($b->refusal($fw, '10.50.3.4'), 'DURG_NEVER_BLOCK');
        $this->assertNull($b->refusal($fw, '10.24.3.17'), 'an internal attacker can be blocked');
    }

    public function test_block_creates_alias_and_rule_then_expiry_removes_the_address(): void
    {
        $c = Company::create(['name' => 'A']);
        $fw = $this->fw($c);
        $alert = $this->alert($fw);
        $this->fakeUnit();

        $this->actingAs($this->user('admin', $c))
            ->postJson(route('alerts.block', $alert), ['ip' => '10.24.3.17', 'hours' => 4, 'comment' => "scan\x07 from lab"])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('block.ip', '10.24.3.17');

        $b = FirewallIpBlock::sole();
        $this->assertSame(4, $b->hours);
        $this->assertSame('scan  from lab', $b->comment, 'control characters are dropped');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/alias/addItem')
            && $r['alias']['name'] === DurgIpBlocker::ALIAS && $r['alias']['content'] === '10.24.3.17');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/filter/addRule')
            && $r['rule']['action'] === 'block' && $r['rule']['quick'] === '1' && $r['rule']['source_net'] === DurgIpBlocker::ALIAS);

        // not yet expired: nothing happens
        $this->artisan('durg:ip-blocks')->assertSuccessful();
        $this->assertNull($b->fresh()->removed_at);

        $this->fakeUnit(aliasExists: true, ruleExists: true);
        $this->travel(5)->hours();
        $this->artisan('durg:ip-blocks')->assertSuccessful();
        $this->assertSame('expired', $b->fresh()->removed_reason);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/alias/setItem/a-1') && $r['alias']['content'] === '');
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/filter/addRule')), 'the rule is added once');
    }

    public function test_blocking_again_extends_instead_of_duplicating(): void
    {
        $c = Company::create(['name' => 'A']);
        $fw = $this->fw($c);
        $alert = $this->alert($fw);
        $this->fakeUnit(aliasExists: true, ruleExists: true);
        $u = $this->user('admin', $c);

        $this->actingAs($u)->postJson(route('alerts.block', $alert), ['ip' => '10.24.3.17', 'hours' => 1])->assertOk();
        $this->actingAs($u)->postJson(route('alerts.block', $alert), ['ip' => '10.24.3.17', 'hours' => 72])->assertOk();
        $this->assertSame(1, FirewallIpBlock::count());
        $this->assertSame(72, FirewallIpBlock::sole()->hours);
    }

    public function test_refuses_other_addresses_monitor_tier_and_bad_hours(): void
    {
        $c = Company::create(['name' => 'A']);
        $u = $this->user('admin', $c);
        $alert = $this->alert($this->fw($c));

        $this->actingAs($u)->postJson(route('alerts.block', $alert), ['ip' => '10.1.1.1', 'hours' => 4])
            ->assertStatus(422)->assertJsonPath('ok', false);
        $this->actingAs($u)->postJson(route('alerts.block', $alert), ['ip' => '10.24.3.17', 'hours' => 5])
            ->assertStatus(422);

        $c2 = Company::create(['name' => 'B']);
        $mon = $this->alert(Firewall::create(['name' => 'FW-2', 'netgate_id' => 'fw-2', 'url' => 'https://192.0.2.2',
            'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c2->id, 'durg_tier' => 'monitor']));
        $this->actingAs($this->user('admin'))->postJson(route('alerts.block', $mon), ['ip' => '10.24.3.17', 'hours' => 4])
            ->assertStatus(422)->assertJsonFragment(['ok' => false]);
        $this->assertSame(0, FirewallIpBlock::count());
        Http::assertNothingSent();
    }

    public function test_readonly_and_other_company_users_cannot_block_or_unblock(): void
    {
        $c = Company::create(['name' => 'A']);
        $alert = $this->alert($this->fw($c));
        $block = FirewallIpBlock::create(['firewall_id' => $alert->firewall_id, 'ip' => '10.24.3.17', 'hours' => 4, 'expires_at' => now()->addHours(4)]);

        $this->actingAs($this->user('readonly', $c))->postJson(route('alerts.block', $alert), ['ip' => '10.24.3.17', 'hours' => 4])->assertForbidden();
        $other = $this->user('admin', Company::create(['name' => 'B']));
        $this->actingAs($other)->postJson(route('alerts.block', $alert), ['ip' => '10.24.3.17', 'hours' => 4])->assertNotFound();
        $this->actingAs($other)->deleteJson(route('ip-blocks.destroy', $block))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_manual_removal_and_unreachable_unit_is_retried(): void
    {
        $c = Company::create(['name' => 'A']);
        $fw = $this->fw($c);
        $block = FirewallIpBlock::create(['firewall_id' => $fw->id, 'ip' => '10.24.3.17', 'hours' => 1, 'expires_at' => now()->subMinute()]);

        $this->fakeUnit(aliasExists: true, ruleExists: true);
        $this->down = true;
        $this->artisan('durg:ip-blocks')->assertSuccessful();
        $this->assertNull($block->fresh()->removed_at, 'kept for a retry');
        $this->assertNotNull($block->fresh()->last_error);

        $this->down = false;
        $this->actingAs($this->user('admin', $c))->deleteJson(route('ip-blocks.destroy', $block))->assertOk();
        $this->assertSame('manual', $block->fresh()->removed_reason);
    }

    /** 3.3: a unit of build 144 keeps the blocks itself; the alias and rule of 143 go away once */
    public function test_blocks_live_on_a_unit_that_offers_it(): void
    {
        $fw = $this->fw(Company::create(['name' => 'Example']));
        FirewallIpBlock::create(['firewall_id' => $fw->id, 'ip' => '203.0.113.9', 'hours' => 4, 'expires_at' => now()->addHours(3)]);
        \App\Models\FirewallSummary::create(['firewall_id' => $fw->id, 'source' => 'summary', 'data' => ['features' => ['block']], 'collected_at' => now()]);
        $calls = [];
        $answer = ['status' => 'ok'];
        Http::fake(function (Request $r) use (&$calls, &$answer) {
            $p = parse_url($r->url(), PHP_URL_PATH);
            if (str_ends_with($p, 'searchRule')) {
                return Http::response(['rows' => [['uuid' => 'r-1', 'description' => DurgIpBlocker::RULE_DESCR], ['uuid' => 'r-2', 'description' => 'mine']]]);
            }
            if (str_ends_with($p, 'searchItem')) {
                return Http::response(['rows' => [['uuid' => 'a-1', 'name' => DurgIpBlocker::ALIAS], ['uuid' => 'a-2', 'name' => 'durg_cms_block2']]]);
            }
            $calls[] = trim(str_replace('/api/', '', $p) . ' ' . ($r->data()['address'] ?? ''));

            return Http::response(str_contains($p, 'durgcms/block') ? $answer : ['result' => 'deleted', 'status' => 'ok']);
        });
        $this->artisan('durg:ip-blocks')->assertSuccessful();
        $this->artisan('durg:ip-blocks')->assertSuccessful();
        $this->assertSame(['durgcms/block/add 203.0.113.9', 'firewall/filter/delRule/r-1', 'firewall/alias/delItem/a-1', 'firewall/alias/reconfigure'], $calls);
        $this->assertTrue($fw->fresh()->blocks_on_unit);

        $calls = [];
        $user = $this->user('admin');
        $blocker = app(DurgIpBlocker::class);
        $b = $blocker->block($this->alert($fw->fresh(), 'ids_src:203.0.113.10'), '203.0.113.10', 4, $user);
        $blocker->remove($b, 'operator', $user);
        $this->assertSame(['durgcms/block/add 203.0.113.10', 'durgcms/block/remove 203.0.113.10'], $calls);
        // an expired block needs no call
        $calls = [];
        $this->travel(5)->hours();
        $this->artisan('durg:ip-blocks')->assertSuccessful();
        $this->assertSame([], $calls);
        $this->assertSame(0, FirewallIpBlock::active()->count());
        // a refusal of the unit is shown
        $answer = ['status' => 'failed', 'message' => 'this is an address of DURG-CMS'];
        $this->expectExceptionMessage('this is an address of DURG-CMS');
        $blocker->block($this->alert($fw->fresh(), 'ids_src:203.0.113.11'), '203.0.113.11', 4, $user);
    }
}
