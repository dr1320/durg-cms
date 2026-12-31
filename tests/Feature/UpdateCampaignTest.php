<?php

namespace Tests\Feature;

use App\Jobs\PushUpdatePackJob;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallSummary;
use App\Models\MaintenanceWindow;
use App\Models\UpdateCampaign;
use App\Models\UpdatePack;
use App\Models\UpdatePackPush;
use App\Models\User;
use App\Services\UpdateCampaigns;
use App\Services\UpdatePusher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/* DURG-CMS 3.3: firmware updates in rings, with a second person, and the lock on HA pairs */
class UpdateCampaignTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private UpdatePack $pack;

    private User $one;

    private User $two;

    private int $n = 10;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/campaign-'.bin2hex(random_bytes(4));
        $this->app->useStoragePath($this->dir);
        mkdir($this->dir.'/app/updates/firmware', 0700, true);
        mkdir($this->dir.'/framework/views', 0700, true);
        mkdir($this->dir.'/logs', 0700, true);
        config(['view.compiled' => $this->dir.'/framework/views']);
        Queue::fake();
        $this->pack = UpdatePack::create(['kind' => 'firmware', 'name' => 'fw.tar', 'sha256' => str_repeat('a', 64), 'size' => 3, 'info' => ['core_release' => '26.7.4_144']]);
        file_put_contents($this->pack->path(), 'abc');
        $this->one = $this->admin('one');
        $this->two = $this->admin('two');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function admin(string $n): User
    {
        return User::create(['name' => $n, 'email' => "{$n}@example.test", 'password' => 'password', 'role' => 'admin']);
    }

    private function unit(string $name, array $more = []): Firewall
    {
        $lab = $more['is_lab'] ?? false;
        unset($more['is_lab']);
        $fw = Firewall::create($more + ['name' => $name, 'netgate_id' => $name, 'url' => 'https://192.0.2.'.$this->n++, 'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw',
            'company_id' => Company::firstOrCreate(['name' => 'Example'])->id]);
        $fw->forceFill(['is_lab' => $lab])->save();

        return $fw;
    }

    /** the update of a unit went well and the unit reports */
    private function healthy(Firewall $fw): void
    {
        UpdatePackPush::where('firewall_id', $fw->id)->latest('id')->first()->update(['state' => 'installed', 'finished_at' => now()]);
        Cache::put('firewall_status_'.$fw->id, ['online' => true], 3600);
        FirewallSummary::updateOrCreate(['firewall_id' => $fw->id], ['source' => 'summary', 'data' => [], 'collected_at' => now()->addMinute()]);
    }

    private function campaign(array $rings, array $more = []): UpdateCampaign
    {
        $this->actingAs($this->one)->post(route('campaigns.store'), $more + ['name' => 'To 144', 'pack' => $this->pack->id, 'rings' => $rings]);

        return UpdateCampaign::latest('id')->firstOrFail();
    }

    private function start(UpdateCampaign $c, string $ring, array $more = [])
    {
        $s = app(UpdateCampaigns::class);
        $c = $c->fresh();

        return $this->actingAs($this->one)->post(route('campaigns.start', $c), $more + ['ring' => $ring, 'hash' => $s->hash($c, $ring), 'phrase' => $s->phrase($c, $ring)]);
    }

    private function decide(UpdateCampaign $c, string $ring, User $u, string $d = 'approved', ?string $reason = null)
    {
        return $this->actingAs($u)->post(route('campaigns.decide', $c), ['decision' => $d, 'hash' => app(UpdateCampaigns::class)->hash($c->fresh(), $ring), 'reason' => $reason]);
    }

    public function test_rings_go_one_after_the_other_with_a_second_person(): void
    {
        [$lab, $a, $b, $x] = [$this->unit('lab', ['is_lab' => true]), $this->unit('a'), $this->unit('b'), $this->unit('x')];
        $c = $this->campaign([$lab->id => 'canary', $a->id => 'pilot', $b->id => 'production', $x->id => 'production']);
        $this->get(route('campaigns.show', $c))->assertOk()->assertSee('UPDATE 1 FIREWALL')->assertSee('not started');
        $this->get(route('campaigns.index'))->assertOk()->assertSee('To 144')->assertSee('0 / 4');
        Queue::assertNothingPushed();

        $this->start($c, 'pilot')->assertSessionHas('error');
        $this->start($c, 'canary', ['phrase' => 'UPDATE 2 FIREWALLS'])->assertSessionHas('error');
        $this->start($c, 'canary')->assertSessionHas('success');            // a lab unit needs no second person
        Queue::assertPushed(PushUpdatePackJob::class, 1);
        $this->start($c, 'canary')->assertSessionHas('error');              // running

        UpdatePackPush::first()->update(['state' => 'installed', 'finished_at' => now()]);
        $this->start($c, 'pilot')->assertSessionHas('error');               // installed, not healthy yet
        $this->healthy($lab);
        FirewallAlert::create(['firewall_id' => $lab->id, 'rule_key' => 'x', 'severity' => 'critical', 'category' => 'x', 'title' => 'Broken', 'evidence' => [], 'count' => 1, 'first_seen_at' => now()->addMinute(), 'last_seen_at' => now()]);
        $this->decide($c, 'pilot', $this->two)->assertSessionHas('error');
        FirewallAlert::query()->delete();

        $this->start($c, 'pilot')->assertSessionHas('error');               // no approval
        $this->decide($c, 'pilot', $this->one)->assertSessionHas('error');  // own campaign
        $this->decide($c, 'pilot', $this->two)->assertSessionHas('success');
        $this->start($c, 'pilot')->assertSessionHas('success');
        $this->assertNotNull(Approval::first()->used_at);
        $this->healthy($a);

        $this->decide($c, 'production', $this->two);
        $this->start($c, 'production')->assertSessionHas('success');
        $this->assertSame(4, UpdatePackPush::count());
        $this->healthy($b);
        $this->healthy($x);
        $this->get(route('campaigns.show', $c))->assertOk();
        $this->assertSame('done', $c->fresh()->status);
    }

    public function test_a_failed_canary_stops_the_campaign(): void
    {
        [$l1, $l2, $p] = [$this->unit('l1', ['is_lab' => true]), $this->unit('l2', ['is_lab' => true]), $this->unit('p')];
        $c = $this->campaign([$l1->id => 'canary', $l2->id => 'canary', $p->id => 'production']);
        $this->start($c, 'canary');
        Http::fake(['*begin' => Http::response(['status' => 'failed', 'message' => 'not enough free disk space'])]);
        [$first, $second] = UpdatePackPush::orderBy('id')->get()->all();
        (new PushUpdatePackJob($first->id))->handle();
        $this->assertSame('stopped', $c->fresh()->status);
        $this->assertStringContainsString('not enough free disk space', $c->fresh()->message);
        (new PushUpdatePackJob($second->id))->handle();                     // had not started yet
        $this->assertStringContainsString('campaign was stopped', $second->fresh()->message);
        Http::assertSentCount(1);
        $this->decide($c, 'production', $this->two)->assertSessionHas('error');
        $this->start($c, 'production')->assertSessionHas('error');
        // after the repair the ring is repeated, for the units that need it
        $this->start($c, 'canary')->assertSessionHas('success');
        $this->assertSame('open', $c->fresh()->status);
        $this->assertSame(4, UpdatePackPush::count());
    }

    public function test_production_waits_for_the_maintenance_window(): void
    {
        [$l, $p] = [$this->unit('l', ['is_lab' => true]), $this->unit('p')];
        $c = $this->campaign([$l->id => 'canary', $p->id => 'production'], ['window_only' => 1]);
        $this->start($c, 'canary');
        $this->healthy($l);
        $this->decide($c, 'production', $this->one, 'override', 'nobody else is on duty')->assertSessionHas('success');
        $this->start($c, 'production')->assertSessionHas('error');
        $this->assertNull(Approval::first()->used_at);
        MaintenanceWindow::create(['firewall_id' => $p->id, 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(), 'reason' => 'update']);
        $this->start($c, 'production')->assertSessionHas('success');
        $this->travel(2)->hours();
        $push = UpdatePackPush::where('firewall_id', $p->id)->firstOrFail();
        (new PushUpdatePackJob($push->id))->handle();
        $this->assertStringContainsString('window has ended', $push->fresh()->message);
    }

    public function test_an_approval_does_not_outlive_a_change(): void
    {
        [$a, $b] = [$this->unit('a'), $this->unit('b')];
        $c = $this->campaign([$a->id => 'canary', $b->id => 'canary']);
        $this->decide($c, 'canary', $this->two)->assertSessionHas('success');
        $c->units()->where('firewall_id', $b->id)->update(['ring' => 'pilot']);
        $this->start($c, 'canary')->assertSessionHas('error');
        Queue::assertNothingPushed();
        $this->post(route('campaigns.cancel', $c));
        $this->start($c, 'canary')->assertSessionHas('error');
    }

    public function test_an_ha_pair_is_never_updated_by_two_pushes_at_once(): void
    {
        $p = $this->unit('primary', ['ha_role' => 'primary', 'is_lab' => true]);
        $s = $this->unit('secondary', ['ha_role' => 'secondary', 'ha_peer_id' => $p->id, 'is_lab' => true]);
        $p->update(['ha_peer_id' => $s->id]);
        $this->actingAs($this->one)->post(route('campaigns.store'), ['name' => 'x', 'pack' => $this->pack->id, 'rings' => [$p->id => 'canary', $s->id => 'pilot']])->assertSessionHas('error');
        $this->assertSame(0, UpdateCampaign::count());

        $push = fn (Firewall $f) => app(UpdatePusher::class)->push($this->pack, [$f], $this->one->id, true, false);
        $this->assertSame(1, $push($s)['queued']);
        $this->assertStringContainsString('HA partner', $push($p->fresh())['skipped'][0]);
        UpdatePackPush::query()->delete();
        $this->assertSame(1, $push($p->fresh())['queued']);
        $this->assertSame(0, $push($s)['queued']);
        UpdatePackPush::query()->delete();
        $r = app(UpdatePusher::class)->push($this->pack, [$p->fresh(), $s], $this->one->id, true, false);
        $this->assertSame([2, 1], [$r['queued'], $r['paired']]);
        $this->assertNotNull(UpdatePackPush::where('firewall_id', $p->id)->first()->wait_for_push_id);
    }

    public function test_firmware_goes_directly_only_to_lab_units_and_only_global_admins_see_campaigns(): void
    {
        [$l, $a] = [$this->unit('l', ['is_lab' => true]), $this->unit('a')];
        $go = fn (array $u) => $this->actingAs($this->one)->post(route('updates.push', ['firmware', $this->pack]), ['scope' => 'units', 'units' => $u, 'reboot' => 1]);
        $go([$l->id, $a->id])->assertSessionHasErrors('pack');
        Queue::assertNothingPushed();
        $go([$l->id])->assertSessionHasNoErrors();
        Queue::assertPushed(PushUpdatePackJob::class, 1);
        $c = $this->campaign([$l->id => 'canary']);
        $this->delete(route('updates.destroy', ['firmware', $this->pack]))->assertSessionHasErrors();
        $group = User::create(['name' => 'g', 'email' => 'g@example.test', 'password' => 'password', 'role' => 'admin', 'company_id' => $a->company_id]);
        $this->actingAs($group)->get(route('campaigns.show', $c))->assertForbidden();
        $this->post(route('campaigns.start', $c), [])->assertForbidden();
        $this->post(route('campaigns.store'), [])->assertForbidden();
    }
}
