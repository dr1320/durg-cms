<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallSummary;
use App\Models\SystemSetting;
use App\Models\TestedRelease;
use App\Models\User;
use App\Services\CapabilityMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/* DURG-CMS 3.3: capability states, their evidence, and the refusal of untested changes */
class CapabilityMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Firewall $fw;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $c = Company::create(['name' => 'Example']);
        $this->fw = Firewall::create(['name' => 'fw1', 'netgate_id' => 'fw1', 'url' => 'https://192.0.2.11', 'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c->id]);
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'admin']));
    }

    private function seen(array $over = []): void
    {
        $this->fw->forceFill($over + ['platform_release' => '4.0.43', 'platform_verified_at' => now(), 'platform_conflict' => null])->save();
    }

    private function state(string $cap = 'rules'): string
    {
        return (new CapabilityMatrix)->state($this->fw->fresh(), $cap)['state'];
    }

    public function test_the_states(): void
    {
        $this->assertSame('stale', $this->state());
        $this->seen();
        $this->assertSame('untested', $this->state());
        TestedRelease::create(['release' => '4.0.43', 'note' => 'lab']);
        $this->assertSame('supported', $this->state());
        $this->assertSame('unavailable', $this->state('summary'));
        FirewallSummary::create(['firewall_id' => $this->fw->id, 'source' => 'summary', 'data' => [], 'collected_at' => now()]);
        $this->assertSame('supported', $this->state('summary'));
        $this->seen(['platform_verified_at' => now()->subHours(25)]);
        $this->assertSame('stale', $this->state());
        $this->seen(['platform_conflict' => 'two releases']);
        $this->assertSame('stale', $this->state());
        $this->seen(['durg_tier' => 'monitor']);
        $this->assertSame('unavailable', $this->state());
        $this->assertSame('supported', $this->state('status'));
    }

    public function test_evidence_comes_from_the_unit_and_disagreement_is_noticed(): void
    {
        $sum = fn (?string $v) => new FirewallSummary(['source' => 'summary', 'data' => ['product_version' => $v], 'collected_at' => now()]);
        $poll = fn (string $v) => ['online' => true, 'data' => ['product_version' => $v, 'release' => '26.7.4_143']];
        $m = new CapabilityMatrix;

        $m->record($this->fw, $sum('4.0.43'), $poll('4.0.43'));
        $this->assertSame(['4.0.43', null], [$this->fw->platform_release, $this->fw->platform_conflict]);
        $m->record($this->fw, $sum('26.7.4_143'), $poll('4.0.43'));
        $this->assertNull($this->fw->platform_conflict);
        $m->record($this->fw, $sum('4.0.44'), $poll('4.0.43'));
        $this->assertSame('4.0.44', $this->fw->platform_release);
        $this->assertStringContainsString('4.0.43', $this->fw->platform_conflict);
        $m->record($this->fw, $sum('4.0.44'), $poll('4.0.44'));
        $this->assertNull($this->fw->platform_conflict);

        $at = $this->fw->platform_verified_at;
        $this->travel(1)->hours();
        $m->record($this->fw, null, ['online' => true, 'data' => ['product_version' => 'DURG-FW']]);
        $this->assertEquals($at, $this->fw->platform_verified_at);
    }

    private function change()
    {
        return $this->from('/home')->post(route('vpn.openvpn.server.store', $this->fw), ['port' => '1194']);
    }

    public function test_changes_are_refused_only_when_switched_on(): void
    {
        Http::fake();
        $refused = fn () => str_starts_with((string) session('error'), 'Not changed:');

        $this->change();
        $this->assertFalse($refused());

        $this->post(route('capabilities.enforce'), ['on' => 1])->assertSessionHas('success');
        Http::fake(fn () => $this->fail('a refused change reached the unit'));
        $this->change()->assertRedirect('/home');
        $this->assertTrue($refused());
        $this->postJson(route('vpn.openvpn.server.store', $this->fw))->assertStatus(409);

        $this->seen();                                   // untested
        $this->change();
        $this->assertTrue($refused());
    }

    public function test_a_lab_unit_accepts_untested_but_not_stale(): void
    {
        SystemSetting::create(['key' => CapabilityMatrix::SETTING, 'value' => '1']);
        $m = new CapabilityMatrix;
        $this->post(route('capabilities.lab', $this->fw), ['on' => 1])->assertSessionHas('success');
        $this->assertNotNull($m->refusal($this->fw->fresh(), 'rules'));
        $this->seen();
        $this->assertNull($m->refusal($this->fw->fresh(), 'rules'));
        $this->fw->forceFill(['is_lab' => false])->save();
        $this->assertNotNull($m->refusal($this->fw->fresh(), 'rules'));
        TestedRelease::create(['release' => '4.0.43', 'note' => 'lab']);
        $this->assertNull((new CapabilityMatrix)->refusal($this->fw->fresh(), 'rules'));
    }

    public function test_bulk_changes_are_refused_per_unit(): void
    {
        SystemSetting::create(['key' => CapabilityMatrix::SETTING, 'value' => '1']);
        Http::fake(fn () => $this->fail('a refused change reached the unit'));
        $this->post(route('firewalls.bulk.store', 'alias'), ['firewall_ids' => (string) $this->fw->id, 'name' => 'a', 'type' => 'host', 'address' => '192.0.2.1']);
        $this->assertStringContainsString('Not changed: fw1', json_encode(session('bulk_results')));
    }

    public function test_the_way_out_of_an_untested_release_stays_open(): void
    {
        SystemSetting::create(['key' => CapabilityMatrix::SETTING, 'value' => '1']);
        $m = new CapabilityMatrix;
        $why = function (string $path) use ($m) {
            $r = Request::create('/firewall/fw1/'.$path, 'POST');
            $r->setRouteResolver(fn () => new class($this->fw)
            {
                public function __construct(private $fw) {}

                public function parameter($n, $d = null)
                {
                    return $n === 'firewall' ? $this->fw : $d;
                }
            });

            return $m->refusalForRequest($r);
        };
        foreach (['system/update', 'diagnostics/reboot', 'status/services', 'configuration/check'] as $p) {
            $this->assertNull($why($p), $p);
        }
        foreach (['firewall/rules', 'firewall/nat/port-forward', 'interfaces/vlans', 'system/user-manager/users', 'diagnostics/backup/restore', 'status/carp/x', 'anything/new'] as $p) {
            $this->assertNotNull($why($p), $p);
        }
    }

    public function test_the_pages(): void
    {
        $this->seen();
        $this->get(route('capabilities.index'))->assertOk()->assertSee('fw1')->assertSee('4.0.43')->assertSee('refuse changes on 1 firewall');
        $this->post(route('capabilities.releases.store'), ['release' => '4.0.43', 'note' => ''])->assertSessionHasErrors('note');
        $this->post(route('capabilities.releases.store'), ['release' => '4.0.43', 'note' => 'lab unit'])->assertSessionHas('success');
        $this->get(route('firewall.capabilities', $this->fw))->assertOk()->assertSee('tested release 4.0.43');
        $this->delete(route('capabilities.releases.destroy', TestedRelease::first()))->assertSessionHas('success');
        $this->assertSame(0, TestedRelease::count());

        $u = User::create(['name' => 'u', 'email' => 'u@example.test', 'password' => 'password', 'role' => 'admin', 'company_id' => $this->fw->company_id]);
        $this->actingAs($u)->get(route('firewall.capabilities', $this->fw))->assertOk();
        $this->get(route('capabilities.index'))->assertForbidden();
        $this->post(route('capabilities.enforce'), ['on' => 1])->assertForbidden();
        $this->post(route('capabilities.lab', $this->fw), ['on' => 1])->assertForbidden();
    }
}
