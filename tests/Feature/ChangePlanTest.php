<?php

namespace Tests\Feature;

use App\Jobs\CheckSafeApplyJob;
use App\Jobs\PushChangePlanJob;
use App\Models\Approval;
use App\Models\ChangePlan;
use App\Models\ChangePlanTarget;
use App\Models\Company;
use App\Models\ConfigBaseline;
use App\Models\ConfigDrift;
use App\Models\ConfigSnapshot;
use App\Models\Firewall;
use App\Models\FirewallSummary;
use App\Models\User;
use App\Services\ChangePusher;
use App\Services\ConfigDriftDetector;
use App\Services\ConfigSnapshotStore;
use App\Services\DurgFwApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeUnit;
use Tests\TestCase;

/* DURG-CMS 3.3: aliases, rules and NAT are planned, approved where needed, and then pushed */
class ChangePlanTest extends TestCase
{
    use RefreshDatabase;

    private const ALIAS = '40000000-0000-4000-8000-000000000001';

    private const RULE = '40000000-0000-4000-8000-000000000002';

    private const DNAT = '20000000-0000-4000-8000-000000000004';

    /** @var array<string, FakeUnit> */
    private array $units = [];

    private Firewall $fw;

    private User $admin;

    private User $second;

    private string $audit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['app.url' => 'https://192.0.2.100', 'logging.channels.durg_audit' => ['driver' => 'single', 'path' => $this->audit = tempnam(sys_get_temp_dir(), 'audit')]]);
        Http::fake(fn ($r) => $this->units[parse_url($r->url(), PHP_URL_HOST)]->answer($r));
        $this->fw = $this->unit('fw1', '192.0.2.11');
        $this->admin = $this->person('one');
        $this->second = $this->person('two');
    }

    private function unit(string $name, string $ip, string $group = 'Example'): Firewall
    {
        $this->units[$ip] = new FakeUnit(file_get_contents(base_path('tests/Fixtures/durgfw-config.xml')));

        return Firewall::create(['name' => $name, 'netgate_id' => $name, 'url' => 'https://'.$ip, 'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw',
            'company_id' => Company::firstOrCreate(['name' => $group])->id]);
    }

    /** the events are logged, without any value of the change */
    private function assertAudited(array $events): void
    {
        $log = (string) file_get_contents($this->audit);
        foreach ($events as $e) {
            $this->assertStringContainsString('"event":"'.$e.'"', str_replace(' ', '', $log));
        }
        $this->assertStringNotContainsString('203.0.113.5', $log);
    }

    private function person(string $n, string $role = 'admin', ?int $company = null): User
    {
        return User::create(['name' => $n, 'email' => "{$n}@example.test", 'password' => 'password', 'role' => $role, 'company_id' => $company]);
    }

    private function box(): FakeUnit
    {
        return $this->units['192.0.2.11'];
    }

    private function rule(array $more = []): array
    {
        return $more + ['type' => 'pass', 'interface' => 'lan', 'ipprotocol' => 'inet', 'protocol' => 'tcp', 'descr' => 'New rule', 'source_type' => 'any', 'destination_type' => 'address',
            'destination_address' => '203.0.113.5', 'destination_port_from' => '443'];
    }

    private function make(array $rule = []): ChangePlan
    {
        $this->actingAs($this->admin)->post(route('firewall.rules.store', $this->fw), $this->rule($rule))->assertRedirect(route('changes.show', $p = ChangePlan::latest('id')->firstOrFail()));

        return $p;
    }

    private function bulk(array $units, array $rule = []): ChangePlan
    {
        $this->actingAs($this->admin)->post(route('firewalls.bulk.store', 'rule'), $rule + ['firewall_ids' => implode(',', array_map(fn ($u) => $u->id, $units)), 'type' => 'pass',
            'interface' => 'lan', 'ipprotocol' => 'inet', 'protocol' => 'tcp', 'dst' => '203.0.113.5', 'dstport' => '443', 'descr' => 'Bulk']);

        return ChangePlan::latest('id')->firstOrFail();
    }

    private function push(ChangePlan $p, ?User $by = null, array $more = [])
    {
        return $this->actingAs($by ?? $this->admin)->post(route('changes.push', $p), $more + ['hash' => $p->hash, 'phrase' => $p->phrase()]);
    }

    public function test_a_change_is_planned_shown_and_pushed_only_on_request(): void
    {
        $p = $this->make();
        $this->assertSame('ready', $p->status);
        $this->assertSame([], $this->box()->writes);
        $this->assertFalse((bool) $this->fw->fresh()->is_dirty);
        $this->get(route('changes.show', $p))->assertOk()->assertSee('New rule')->assertSee('203.0.113.5')->assertSee('added')->assertDontSee('Emergency override');
        $this->get(route('changes.index'))->assertOk()->assertSee('Add firewall rule', false);

        $this->push($p)->assertSessionHas('success');
        $p->refresh();
        $this->assertSame('done', $p->status, (string) $p->targets[0]->message);
        $this->assertSame(['filter/setRule', 'filter/apply'], $this->box()->writes);
        $uuid = $p->targets[0]->operations[0]['uuid'];
        $this->assertSame('203.0.113.5', $this->box()->find("//rules/rule[@uuid='{$uuid}']/destination_net")->textContent);
        // a second push of the same plan is refused
        $this->push($p)->assertSessionHas('error');
        $this->assertCount(2, $this->box()->writes);
        $this->assertAudited(['change-plan', 'change-push', 'change-push-result']);
        // the stored operations are encrypted
        $this->assertStringNotContainsString('203.0.113.5', (string) DB::table('change_plan_targets')->value('operations'));
    }

    public function test_the_page_scripts_get_the_plan_as_target(): void
    {
        $this->actingAs($this->admin)->postJson(route('firewall.rules.store', $this->fw), $this->rule())
            ->assertOk()->assertJson(['success' => true, 'redirect' => route('changes.show', ChangePlan::firstOrFail())]);
    }

    public function test_editing_sends_only_what_differs_and_can_empty_a_port(): void
    {
        $this->box()->find('//rules/rule')->appendChild($this->box()->doc->createElement('destination_port', '8080'));
        $this->box()->find('//rules/rule')->appendChild($this->box()->doc->createElement('tag', 'keep'));
        $this->box()->find('//rules/rule')->appendChild($this->box()->doc->createElement('ipprotocol', 'inet'));
        $this->actingAs($this->admin)->put(route('firewall.rules.update', [$this->fw, self::RULE]), $this->rule(['protocol' => 'any', 'source_type' => 'lan', 'destination_type' => 'any', 'destination_port_from' => '', 'descr' => 'LAN out']));
        $t = ChangePlanTarget::firstOrFail();
        $this->assertSame(['destination_port' => ''], $t->operations[0]['fields'], json_encode($t->operations));
        $this->push(ChangePlan::firstOrFail());
        $this->assertSame('', $this->box()->find('//rules/rule/destination_port')->textContent);
        $this->assertSame('keep', $this->box()->find('//rules/rule/tag')->textContent);
        $this->assertSame('done', $t->fresh()->status, (string) $t->fresh()->message);
    }

    public function test_switch_move_and_delete_name_exact_entries(): void
    {
        $two = '40000000-0000-4000-8000-0000000000aa';
        $list = $this->box()->find('//rules');
        $n = $list->appendChild($this->box()->find('//rules/rule')->cloneNode(true));
        $n->setAttribute('uuid', $two);
        $this->box()->set("//rules/rule[@uuid='{$two}']/sequence", '7');
        $this->actingAs($this->admin);

        $this->post(route('firewall.rules.move', [$this->fw, $two]), ['direction' => 'up', 'interface' => 'lan']);
        $ops = ChangePlanTarget::latest('id')->first()->operations;
        $this->assertEqualsCanonicalizing([[$two, ['sequence' => '1']], [self::RULE, ['sequence' => '7']]], array_map(fn ($o) => [$o['uuid'], $o['fields']], $ops));

        $this->patch(route('firewall.rules.toggle', [$this->fw, self::RULE]));
        $o = ChangePlanTarget::latest('id')->first()->operations;
        $this->assertSame([self::RULE, ['enabled' => '0']], [$o[0]['uuid'], $o[0]['fields']]);

        $this->post(route('firewall.rules.bulk-action', $this->fw), ['action' => 'delete', 'trackers' => [self::RULE, $two]]);
        $p = ChangePlan::latest('id')->first();
        $this->assertSame(['del', 'del'], array_column($p->targets[0]->operations, 'op'));
        $this->push($p);
        $this->assertSame('done', $p->fresh()->status, (string) $p->targets[0]->fresh()->message);
        $this->assertNull($this->box()->find('//rules/rule'));
    }

    public function test_aliases_and_nat_go_through_plans(): void
    {
        $this->actingAs($this->admin);
        $this->box()->set('//alias/enabled', '0');
        $this->put(route('firewall.aliases.update', [$this->fw, self::ALIAS]), ['name' => 'servers', 'type' => 'host', 'descr' => 'Servers', 'address' => ['198.51.100.11', '198.51.100.10', '198.51.100.12'], 'detail' => []]);
        $o = ChangePlanTarget::latest('id')->first()->operations[0];
        $this->assertSame(['content'], array_keys($o['fields']), 'a disabled alias stays disabled');
        $this->push(ChangePlan::latest('id')->first());
        $this->assertStringContainsString('198.51.100.12', $this->box()->find('//alias/content')->textContent);
        $this->assertContains('alias/reconfigure', $this->box()->writes);

        $this->patch(route('firewall.nat.port-forward.toggle', [$this->fw, self::DNAT]));
        $p = ChangePlan::latest('id')->first();
        $this->assertSame('1', $p->targets[0]->operations[0]['fields']['disabled']);
        $this->push($p);
        $this->assertSame('1', $this->box()->find('//nat/rule/disabled')->textContent);

        $this->patch(route('firewall.nat.outbound.mode', $this->fw), ['mode' => 'hybrid']);
        $p = ChangePlan::latest('id')->first();
        $this->push($p);
        $this->assertSame('done', $p->fresh()->status, (string) $p->targets[0]->fresh()->message);
        $this->assertSame('hybrid', $this->box()->find('//nat/outbound/mode')->textContent);
    }

    public function test_a_changed_unit_makes_the_plan_stale(): void
    {
        $p = $this->make();
        $this->box()->set('//rules/rule/description', 'changed on the unit');
        $this->push($p);
        $this->assertSame('stale', $p->targets[0]->fresh()->status);
        $this->assertSame([], $this->box()->writes);
        // an unrelated change does not
        $p = $this->make();
        $this->box()->set('//system/domain', 'other.example');
        $this->box()->find('//Firewall/Filter')->appendChild($this->box()->doc->createElement('npt'));       // an empty section
        $this->push($p);
        $this->assertSame('done', $p->fresh()->status);
    }

    public function test_changed_content_and_an_expired_plan_are_refused(): void
    {
        $p = $this->make();
        $t = $p->targets[0];
        $ops = $t->operations;
        $ops[0]['fields']['destination_net'] = 'any';
        $t->update(['operations' => $ops]);
        $this->push($p)->assertSessionHas('error');
        $this->push($p, null, ['hash' => str_repeat('0', 64)])->assertSessionHas('error');
        $p = $this->make();
        $this->travel(25)->hours();
        $this->push($p)->assertSessionHas('error');
        $this->assertSame([], $this->box()->writes);
    }

    public function test_several_firewalls_need_a_second_person_and_the_exact_phrase(): void
    {
        $fw2 = $this->unit('fw2', '192.0.2.12');
        $p = $this->bulk([$this->fw, $fw2]);
        $this->assertSame('ready', $p->status);
        $this->assertSame('PUSH TO 2 FIREWALLS', $p->phrase());
        $this->get(route('changes.show', $p))->assertOk()->assertDontSee('Configuration pushed');
        $decide = fn (User $u, string $d, array $more = []) => $this->actingAs($u)->post(route('changes.decide', $p), $more + ['decision' => $d, 'hash' => $p->hash]);

        $this->push($p)->assertSessionHas('error');                          // not approved
        $decide($this->admin, 'approved')->assertSessionHas('error');         // own plan
        $decide($this->person('op', 'user', $this->fw->company_id), 'approved')->assertForbidden();
        $decide($this->person('ro', 'readonly', $this->fw->company_id), 'approved')->assertForbidden();
        $decide($this->second, 'approved', ['hash' => str_repeat('a', 64)])->assertSessionHas('error');
        $this->assertSame(0, Approval::count());
        $this->actingAs($this->second)->get(route('changes.show', $p))->assertOk()->assertSee('Approve');
        $decide($this->second, 'approved')->assertSessionHas('success');

        $this->push($p, null, ['phrase' => 'PUSH TO 3 FIREWALLS'])->assertSessionHas('error');
        $this->push($p, null, ['phrase' => ''])->assertSessionHas('error');
        $this->assertSame([], $this->box()->writes);
        $this->push($p)->assertSessionHas('success');
        $this->assertSame('done', $p->fresh()->status);
        $this->assertNotNull(Approval::first()->used_at);
        $this->assertNotSame([], $this->units['192.0.2.12']->writes);

        // the used approval does not open the plan again
        $p->update(['status' => 'ready']);
        $this->push($p)->assertSessionHas('error');
        // and an approval of one plan is not one for the next
        $this->push($this->bulk([$this->fw, $fw2], ['descr' => 'Other']))->assertSessionHas('error');
    }

    public function test_the_emergency_override_needs_a_reason_and_is_reviewed(): void
    {
        $p = $this->bulk([$this->fw, $this->unit('fw2', '192.0.2.12')]);
        $post = fn (User $u, array $d) => $this->actingAs($u)->post(route('changes.decide', $p), $d + ['hash' => $p->hash]);
        $post($this->person('group', 'admin', $this->fw->company_id), ['decision' => 'override', 'reason' => 'nobody else is here'])->assertSessionHas('error');
        $post($this->admin, ['decision' => 'override', 'reason' => 'x'])->assertSessionHas('error');
        $post($this->second, ['decision' => 'rejected', 'reason' => 'not now']);
        $post($this->admin, ['decision' => 'override', 'reason' => 'nobody else is here'])->assertSessionHas('error');
        Approval::query()->delete();
        $post($this->admin, ['decision' => 'override', 'reason' => 'nobody else is here'])->assertSessionHas('success');
        $this->push($p)->assertSessionHas('success');
        $this->assertSame('done', $p->fresh()->status);
        $this->assertAudited(['approval-override']);
        $this->get(route('changes.index'))->assertSee('nobody else is here');
        $a = Approval::firstOrFail();
        $this->actingAs($this->admin)->post(route('changes.review', $a))->assertSessionHas('error');
        $this->actingAs($this->second)->post(route('changes.review', $a))->assertSessionHas('success');
        $this->assertSame($this->second->id, $a->fresh()->reviewed_by);
    }

    public function test_plans_of_another_group_are_not_visible(): void
    {
        $p = $this->make();
        $other = $this->person('other', 'admin', Company::create(['name' => 'Other'])->id);
        $this->actingAs($other)->get(route('changes.show', $p))->assertNotFound();
        $this->push($p, $other)->assertNotFound();
        $this->post(route('changes.decide', $p), ['decision' => 'approved', 'hash' => $p->hash])->assertNotFound();
        $this->post(route('changes.cancel', $p))->assertNotFound();
        $this->get(route('changes.index'))->assertOk()->assertDontSee('New rule');
        $this->push($p, $this->person('ro', 'readonly', $this->fw->company_id))->assertForbidden();
        $this->assertSame([], $this->box()->writes);
    }

    public function test_the_management_connection_is_protected(): void
    {
        $refused = function (array $rule, string $why) {
            $p = $this->make($rule);
            $this->assertSame('refused', $p->status, json_encode($rule));
            $this->assertStringContainsString($why, implode(' ', $p->targets[0]->refusals));
            $this->push($p)->assertSessionHas('error');
        };
        // no alias durg_cms: a block of DURG-CMS on the way in
        $refused(['type' => 'block', 'protocol' => 'any', 'destination_type' => 'any', 'destination_port_from' => ''], 'blocks DURG-CMS');
        $refused(['type' => 'block', 'source_type' => 'network', 'source_address' => '192.0.2.0/24', 'destination_address' => '192.0.2.11'], 'blocks DURG-CMS');
        $this->assertSame('ready', $this->make(['type' => 'block', 'source_type' => 'network', 'source_address' => '198.51.100.0/24', 'destination_type' => 'any'])->status);
        $this->assertSame('ready', $this->make(['type' => 'block', 'destination_type' => 'any', 'destination_port_from' => '25'])->status);

        // not decidable: a second person
        $p = $this->make(['type' => 'block', 'source_type' => 'address', 'source_address' => 'host.example', 'destination_type' => 'any']);
        $this->assertSame('ready', $p->status);
        $this->assertNotEmpty($p->targets[0]->warnings);
        $this->push($p)->assertSessionHas('error');

        // an alias that makes an existing block rule hit DURG-CMS
        $r = $this->box()->find('//rules/rule');
        $this->box()->set('//rules/rule/action', 'block');
        $this->box()->set('//rules/rule/source_net', 'servers');
        $this->put(route('firewall.aliases.update', [$this->fw, self::ALIAS]), ['name' => 'servers', 'type' => 'host', 'descr' => 'Servers', 'address' => ['192.0.2.100'], 'detail' => []]);
        $this->assertSame('refused', ChangePlan::latest('id')->first()->status);

        // the alias of an enrolled unit cannot be touched, and its automatic pass rule makes inbound blocks harmless
        $a = $this->box()->find('//alias')->cloneNode(true);
        $a->setAttribute('uuid', $own = '40000000-0000-4000-8000-0000000000bb');
        $this->box()->find('//aliases')->appendChild($a);
        $this->box()->set("//alias[@uuid='{$own}']/name", 'durg_cms');
        $this->delete(route('firewall.aliases.destroy', [$this->fw, $own]));
        $this->assertSame('refused', ChangePlan::latest('id')->first()->status);
        $this->assertSame('ready', $this->make(['type' => 'block', 'protocol' => 'any', 'destination_type' => 'any', 'destination_port_from' => ''])->status);
        $this->assertSame([], $this->box()->writes);
    }

    public function test_a_port_forward_cannot_take_the_management_port(): void
    {
        $this->box()->set('//interfaces/wan/ipaddr', '192.0.2.11');
        $new = fn (string $port) => $this->actingAs($this->admin)->post(route('firewall.nat.port-forward.store', $this->fw), ['interface' => 'wan', 'protocol' => 'tcp', 'ipprotocol' => 'inet',
            'src' => 'any', 'source_type' => 'any', 'dst' => 'wanip', 'destination_type' => 'wanip', 'dstport' => $port, 'destination_port_from' => $port, 'target' => '198.51.100.10', 'local_port' => $port, 'local-port' => $port, 'descr' => 'Web', 'associated_rule_id' => 'none', 'natreflection' => 'system-default']);
        $new('443');
        $t = ChangePlanTarget::latest('id')->first();
        $this->assertSame('refused', $t?->status, json_encode([session('error'), session('errors')?->all(), $t?->operations]));
        $new('8443');
        $this->assertSame('ready', ChangePlanTarget::latest('id')->first()->status);
    }

    public function test_a_refused_entry_takes_the_others_back(): void
    {
        $two = '40000000-0000-4000-8000-0000000000aa';
        $n = $this->box()->find('//rules')->appendChild($this->box()->find('//rules/rule')->cloneNode(true));
        $n->setAttribute('uuid', $two);
        $this->actingAs($this->admin)->post(route('firewall.rules.bulk-action', $this->fw), ['action' => 'disable', 'trackers' => [self::RULE, $two]]);
        $this->box()->refuse = $two;
        $p = ChangePlan::firstOrFail();
        $this->push($p);
        $t = $p->targets[0]->fresh();
        $this->assertSame('failed', $t->status);
        $this->assertStringContainsString('not a valid address', $t->message);
        $this->assertStringContainsString('<enabled>1</enabled><sequence>1</sequence>', $this->box()->xml());
        $this->assertStringContainsString('were taken back', $t->message);
        $this->assertSame('failed', $p->fresh()->status);
        $this->assertSame(['0' => '1', '1' => '1'], array_map(fn ($x) => $this->box()->find("//rules/rule[@uuid='{$x}']/enabled")->textContent, [self::RULE, $two]));
    }

    public function test_an_unreachable_unit_cannot_be_planned_or_is_reported(): void
    {
        $this->box()->dead = true;
        $p = null;
        $this->actingAs($this->admin)->post(route('firewall.rules.store', $this->fw), $this->rule());
        $p = ChangePlan::firstOrFail();
        $this->assertSame('refused', $p->status);
        $this->box()->dead = false;
        $p = $this->make();
        $this->box()->dead = true;
        $this->push($p);
        $this->assertSame('failed', $p->targets[0]->fresh()->status);
    }

    public function test_an_approved_push_moves_a_clean_baseline(): void
    {
        $store = app(ConfigSnapshotStore::class);
        $snap = $store->add($this->fw, $this->box()->xml(), 'manual');
        ConfigBaseline::create(['firewall_id' => $this->fw->id, 'config_snapshot_id' => $snap->id, 'approved_by' => $this->admin->id, 'note' => 'start']);
        app(ConfigDriftDetector::class)->check($this->fw);
        $this->push($this->make());
        $this->assertSame(0, ConfigDrift::firstOrFail()->changes);
        $this->assertSame(2, ConfigBaseline::count());
        // a unit that had drifted keeps its baseline
        $this->box()->set('//system/domain', 'other.example');
        $this->push($this->make(['descr' => 'Second']));
        $this->assertSame(2, ConfigBaseline::count());
        $this->assertGreaterThan(1, ConfigDrift::firstOrFail()->changes);
        $this->assertGreaterThan(3, ConfigSnapshot::count());
    }

    public function test_the_secondary_of_a_pair_is_not_changed_and_an_interrupted_push_is_reported(): void
    {
        $peer = $this->unit('fw2', '192.0.2.12');
        $this->fw->update(['ha_role' => 'secondary', 'ha_peer_id' => $peer->id]);
        $this->assertSame('refused', $this->make()->status);
        $this->fw->update(['ha_role' => null, 'ha_peer_id' => null]);

        Queue::fake([PushChangePlanJob::class]);
        $p = $this->make();
        $this->push($p);
        $this->assertSame('pushing', $p->fresh()->status);
        (new PushChangePlanJob($p->targets[0]->fresh()))->failed(new \RuntimeException('timeout'));
        $this->assertSame('failed', $p->fresh()->status);
    }

    public function test_reading_the_pages_and_other_writes_are_not_recorded(): void
    {
        $this->actingAs($this->admin)->post(route('firewall.rules.store', $this->fw), ['type' => 'pass'])->assertSessionMissing('nothing');
        $n = ChangePlan::count();
        $api = new DurgFwApiService($this->fw);
        $api->switchFirewallRule(self::RULE, false);
        $this->assertSame(['filter/toggleRule', 'filter/apply'], $this->box()->writes);
        $this->assertSame($n, ChangePlan::count());
    }

    /** the unit side of safe apply (DURG-FW kit 144) */
    private function safeUnit(): object
    {
        FirewallSummary::create(['firewall_id' => $this->fw->id, 'source' => 'summary', 'data' => ['features' => ['safeapply', 'block']], 'collected_at' => now()]);
        $sa = (object) ['state' => 'none', 'calls' => [], 'before' => ''];
        $box = $this->box();
        $back = function () use ($sa, $box) {
            $box->doc->loadXML($sa->before);
            $sa->state = 'rolled_back';
        };
        $sa->expire = $back;
        $box->extra = [
            'safeapply/begin' => function ($b) use ($sa, $box) {
                $sa->calls[] = 'begin';
                $sa->state = 'pending';
                $sa->before = $box->xml();

                return ['status' => 'ok', 'id' => str_repeat('a', 32), 'deadline' => time() + $b['seconds']];
            },
            'safeapply/confirm' => function () use ($sa) {
                $sa->calls[] = 'confirm';
                $ok = $sa->state === 'pending';
                $sa->state = $ok ? 'confirmed' : $sa->state;

                return ['status' => $ok ? 'ok' : 'failed'];
            },
            'safeapply/cancel' => function () use ($sa, $back) {
                $sa->calls[] = 'cancel';
                $back();

                return ['status' => 'ok', 'state' => 'rolled_back'];
            },
            'safeapply/status' => fn () => ['status' => 'ok', 'state' => $sa->state, 'message' => 'not confirmed in time'],
        ];

        return $sa;
    }

    public function test_safe_apply_is_confirmed_over_a_new_connection(): void
    {
        $sa = $this->safeUnit();
        $p = $this->make();
        $this->get(route('changes.show', $p))->assertSee('takes the change back by itself');
        $this->push($p);
        $this->assertSame('done', $p->fresh()->status, (string) $p->targets[0]->fresh()->message);
        $this->assertSame(['begin', 'confirm'], $sa->calls);
        $this->assertSame('unit', $p->targets[0]->fresh()->rollback);
    }

    public function test_a_refused_entry_is_cancelled_on_the_unit(): void
    {
        $sa = $this->safeUnit();
        $p = $this->make();
        $this->box()->refuse = 'setRule';
        $this->push($p);
        $this->assertSame(['begin', 'cancel'], $sa->calls);
        $this->assertStringContainsString('took the change back', $p->targets[0]->fresh()->message);
        // a unit that does not start a safe apply gets nothing
        $this->box()->refuse = null;
        $this->box()->writes = [];
        $this->box()->extra['safeapply/begin'] = fn () => ['status' => 'failed', 'message' => 'cron does not run'];
        $p = $this->make();
        $this->push($p);
        $this->assertStringContainsString('cron does not run', $p->targets[0]->fresh()->message);
        $this->assertSame([], $this->box()->writes);
    }

    public function test_a_unit_that_was_cut_off_takes_the_change_back(): void
    {
        Queue::fake([CheckSafeApplyJob::class]);
        $sa = $this->safeUnit();
        $p = $this->make();
        $this->box()->extra['filter/apply'] = function () {
            $this->box()->dead = true;

            return ['status' => 'ok'];
        };
        $this->push($p);
        $t = $p->targets[0]->fresh();
        $this->assertSame('pushing', $t->status);
        Queue::assertPushed(CheckSafeApplyJob::class, 1);
        $again = fn () => app(ChangePusher::class)->checkAgain($t);
        $again();                                       // still cut off
        Queue::assertPushed(CheckSafeApplyJob::class, 2);
        $this->travel(6)->minutes();
        $again();                                       // over, but not back yet
        Queue::assertPushed(CheckSafeApplyJob::class, 3);
        $this->assertSame('pushing', $t->fresh()->status);
        ($sa->expire)();
        $this->box()->dead = false;
        $again();
        $this->assertSame('rolled_back', $t->fresh()->status);
        $this->assertSame('failed', $p->fresh()->status);
        $this->get(route('changes.show', $p))->assertSee('from before the push');

        // back within the time: confirmed
        $p = $this->make();
        $this->push($p);
        $t = $p->targets[0]->fresh();
        $this->box()->dead = false;
        app(ChangePusher::class)->checkAgain($t);
        $this->assertSame('done', $t->fresh()->status, (string) $t->fresh()->message);

        // never back
        $p = $this->make();
        $this->push($p);
        $this->travel(20)->minutes();
        app(ChangePusher::class)->checkAgain($p->targets[0]);
        $this->assertSame('failed', $p->targets[0]->fresh()->status);
    }

    public function test_rules_with_the_same_number_or_none_can_be_moved(): void
    {
        [$b, $c] = ['40000000-0000-4000-8000-0000000000aa', '40000000-0000-4000-8000-0000000000bb'];
        foreach ([[$b, '1'], [$c, '']] as [$id, $n]) {
            $this->box()->find('//rules')->appendChild($this->box()->find('//rules/rule')->cloneNode(true))->setAttribute('uuid', $id);
            $this->box()->set("//rules/rule[@uuid='{$id}']/sequence", $n);
        }
        $this->actingAs($this->admin)->post(route('firewall.rules.move', [$this->fw, $c]), ['direction' => 'up', 'interface' => 'lan']);
        $ops = ChangePlanTarget::firstOrFail()->operations;
        $this->assertSame([[$c, ['sequence' => '2']], [$b, ['sequence' => '3']]], array_map(fn ($o) => [$o['uuid'], $o['fields']], $ops));
    }

    public function test_switching_any_nat_rule_changes_only_the_switch(): void
    {
        $add = function (string $list, string $id, array $fields) {
            $doc = $this->box()->doc;
            $l = $this->box()->find('//Firewall/Filter/'.$list) ?? $this->box()->find('//Firewall/Filter')->appendChild($doc->createElement($list));
            $r = $l->appendChild($doc->createElement('rule'));
            $r->setAttribute('uuid', $id);
            foreach ($fields as $k => $v) {
                $r->appendChild($doc->createElement($k, $v));
            }
        };
        $all = ['enabled' => '1', 'interface' => 'wan', 'source_net' => '198.51.100.20', 'destination_net' => 'any', 'description' => 'Keep me'];
        $add('onetoone', $one = '60000000-0000-4000-8000-0000000000a1', $all + ['external' => '203.0.113.200', 'type' => 'binat']);
        $add('snatrules', $out = '60000000-0000-4000-8000-0000000000a2', $all + ['target' => '203.0.113.201', 'log' => '1']);
        $this->actingAs($this->admin);
        foreach ([['one-to-one', $one, 'enabled', '0'], ['outbound', $out, 'enabled', '0'], ['port-forward', self::DNAT, 'disabled', '1']] as [$page, $id, $field, $value]) {
            $this->patch(route("firewall.nat.{$page}.toggle", [$this->fw, $id]));
            $op = collect(ChangePlanTarget::latest('id')->firstOrFail()->operations)->firstWhere('uuid', $id);
            $this->assertSame([$field => $value], $op['fields'], $page);
        }
        $this->push(ChangePlan::orderBy('id')->firstOrFail());
        $this->assertSame('203.0.113.200', $this->box()->find("//onetoone/rule[@uuid='{$one}']/external")->textContent);
        $this->assertSame('0', $this->box()->find("//onetoone/rule[@uuid='{$one}']/enabled")->textContent);
    }
}
