<?php

namespace Tests\Feature;

use App\Mail\AlertMail;
use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\FirewallSummary;
use App\Models\MaintenanceWindow;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\VpnExpectation;
use App\Services\DurgAlertMailer;
use App\Services\DurgAlertRules;
use App\Services\DurgSecurityCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/* DURG-CMS 3.3: one alert per problem with its history, maintenance windows, VPN / gateway quality / missing summary */
class IncidentTest extends TestCase
{
    use RefreshDatabase;

    private Firewall $fw;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->fw = $this->unit('fw1');
        $this->admin = $this->user('admin');
    }

    private function unit(string $name, string $company = 'Example'): Firewall
    {
        return Firewall::create(['name' => $name, 'netgate_id' => $name, 'url' => 'https://192.0.2.11', 'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw',
            'company_id' => Company::firstOrCreate(['name' => $company])->id]);
    }

    private function user(string $role, ?int $company = null): User
    {
        return User::create(['name' => $role, 'email' => $role.$company.'@example.test', 'password' => 'password', 'role' => $role, 'company_id' => $company]);
    }

    private function poll(array $gateway, ?FirewallSummary $sum = null): array
    {
        $rules = new DurgAlertRules;
        $r = $rules->evaluate($this->fw, ['online' => true, 'data' => ['gateways' => [$gateway]]], $sum, null, null);
        $rules->sync($this->fw, $r);

        return array_column($r['alerts'], 'key');
    }

    private function mailOn(): void
    {
        foreach (['alert_mail_enabled' => '1', 'alert_mail_to_critical' => 'noc@example.test', 'alert_mail_to_high' => 'noc@example.test', 'alert_mail_to_warning' => 'noc@example.test',
            'alert_mail_resolved' => '1', 'mail_driver' => 'smtp', 'smtp_host' => 'mail.example', 'smtp_port' => '25', 'smtp_encryption' => 'none', 'mail_from_address' => 'cms@example.test'] as $k => $v) {
            SystemSetting::updateOrCreate(['key' => $k], ['value' => $v]);
        }
        Mail::fake();
    }

    public function test_a_flapping_gateway_is_one_alert_with_its_history(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->poll(['name' => 'WAN', 'status' => 'down']);
            $this->travel(5)->minutes();
            $this->poll(['name' => 'WAN', 'status' => 'online', 'loss' => '0.0 %', 'delay' => '5 ms']);
            $this->travel(5)->minutes();
        }
        $a = FirewallAlert::where('rule_key', 'gw:WAN')->get();
        $this->assertCount(1, $a);
        $this->assertSame(['opened', 'resolved', 'reopened', 'resolved', 'reopened', 'resolved'], $a[0]->events->pluck('event')->all());

        $this->travel(2)->hours();
        $this->poll(['name' => 'WAN', 'status' => 'down']);
        $this->assertSame(2, FirewallAlert::where('rule_key', 'gw:WAN')->count());
        $this->actingAs($this->admin)->get(route('firewall.alerts', $this->fw).'?state=all')->assertOk()->assertSee('reopened');
    }

    public function test_acknowledging_is_part_of_the_history(): void
    {
        $this->poll(['name' => 'WAN', 'status' => 'down']);
        $a = FirewallAlert::firstOrFail();
        $this->actingAs($this->admin)->postJson(route('alerts.acknowledge', $a), ['comment' => 'provider called'])->assertOk();
        $e = $a->events()->where('event', 'acknowledged')->firstOrFail();
        $this->assertSame(['provider called', $this->admin->id], [$e->detail, $e->user_id]);
    }

    public function test_gateway_quality_and_a_missing_summary(): void
    {
        $this->assertSame([], $this->poll(['name' => 'WAN', 'status' => 'online', 'loss' => '3.0 %', 'delay' => '40.1 ms']));
        $this->assertSame(['gwq:WAN'], $this->poll(['name' => 'WAN', 'status' => 'online', 'loss' => '25.0 %', 'delay' => '40.1 ms']));
        $this->assertSame(['gwq:WAN'], $this->poll(['name' => 'WAN', 'status' => 'online', 'loss' => '0.0 %', 'delay' => '812.4 ms']));
        $sum = new FirewallSummary(['source' => 'summary', 'data' => [], 'collected_at' => now()->subMinutes(61)]);
        $this->assertSame(['summary_stale'], $this->poll(['name' => 'WAN', 'status' => 'online'], $sum));
        $sum->collected_at = now()->subMinutes(20);
        $this->assertSame([], $this->poll(['name' => 'WAN', 'status' => 'online'], $sum));
    }

    private function vpn(string $state, ?int $minutes, int $ipsec = 0, int $total = 1): FirewallSummary
    {
        return new FirewallSummary(['source' => 'summary', 'collected_at' => now(), 'data' => DurgSecurityCollector::normalize(['schema' => 1, 'vpn' => ['wireguard_peers' => $total,
            'ipsec_established' => $ipsec, 'peers' => [['tunnel' => 'wg1', 'endpoint' => '203.0.113.9:51820', 'state' => $state, 'last_handshake' => $minutes === null ? null : now()->subMinutes($minutes)->toIso8601String()]]]])]);
    }

    public function test_only_expected_vpn_connections_raise_an_alert(): void
    {
        $gw = ['name' => 'WAN', 'status' => 'online'];
        $this->assertSame([], $this->poll($gw, $this->vpn('idle', 90)));

        $s = $this->vpn('connected', 1);
        $s->firewall_id = $this->fw->id;
        $s->save();
        $this->actingAs($this->admin)->get(route('firewall.alerts', $this->fw))->assertSee('wg1 203.0.113.9:51820');
        $this->post(route('firewall.vpn-expected', $this->fw), ['peers' => ['wg1|203.0.113.9', 'wg1|unknown'], 'ipsec' => 2])->assertSessionHas('success');
        $this->assertSame(2, VpnExpectation::count());

        $this->assertSame([], $this->poll($gw, $this->vpn('connected', 1, 2)));
        $this->assertSame([], $this->poll($gw, $this->vpn('idle', 5, 2)));
        $this->assertSame(['vpn:wireguard:wg1|203.0.113.9'], $this->poll($gw, $this->vpn('idle', 30, 2)));
        $this->assertSame(['vpn:ipsec:established'], $this->poll($gw, $this->vpn('connected', 1, 1)));
        VpnExpectation::where('kind', 'wireguard')->update(['peer' => 'wg9|192.0.2.99']);
        $this->assertSame([], $this->poll($gw, $this->vpn('connected', 1, 2, 40)));        // more peers than the unit lists: not known
        $this->assertSame(['vpn:wireguard:wg9|192.0.2.99'], $this->poll($gw, $this->vpn('connected', 1, 2)));
    }

    public function test_mails_wait_for_the_end_of_a_window(): void
    {
        $this->mailOn();
        $this->actingAs($this->admin)->post(route('maintenance.store'), ['target' => 'unit:'.$this->fw->id, 'hours' => 1, 'reason' => 'new switch'])->assertSessionHas('success');
        $this->poll(['name' => 'WAN', 'status' => 'down']);
        (new DurgAlertMailer)->runImmediate();
        (new DurgAlertMailer)->runImmediate();
        Mail::assertNothingSent();
        $a = FirewallAlert::firstOrFail();
        $this->assertSame(['opened', 'held'], $a->events->pluck('event')->all());

        $this->travel(61)->minutes();
        (new DurgAlertMailer)->runImmediate();
        (new DurgAlertMailer)->runImmediate();
        Mail::assertSent(AlertMail::class, 1);
        $this->assertSame('mailed', $a->fresh()->events->last()->event);
    }

    public function test_a_problem_reported_as_resolved_is_mailed_again(): void
    {
        $this->mailOn();
        $run = fn (string $st) => [$this->poll(['name' => 'WAN', 'status' => $st]), (new DurgAlertMailer)->runImmediate(), $this->travel(5)->minutes()];
        $run('down');
        $run('online');
        Mail::assertSent(AlertMail::class, 2);     // problem, resolved
        $run('down');
        Mail::assertSent(AlertMail::class, 3);
    }

    public function test_windows_of_a_group_and_the_fleet(): void
    {
        $other = $this->unit('fw2', 'Other');
        $w = MaintenanceWindow::create(['company_id' => $this->fw->company_id, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'reason' => 'r']);
        $this->assertSame([$this->fw->id], MaintenanceWindow::heldUnits());
        $this->assertNull(MaintenanceWindow::of($other));
        $w->update(['company_id' => null]);
        $this->assertCount(2, MaintenanceWindow::heldUnits());
        $w->update(['starts_at' => now()->addMinute()]);
        $this->assertSame([], MaintenanceWindow::heldUnits());
    }

    public function test_who_may_set_windows(): void
    {
        $other = $this->unit('fw2', 'Other');
        $post = fn (string $t) => $this->post(route('maintenance.store'), ['target' => $t, 'hours' => 1, 'reason' => 'x']);
        $this->actingAs($this->user('admin', $this->fw->company_id));
        $post('fleet')->assertForbidden();
        $post('unit:'.$other->id)->assertNotFound();
        $post('group:'.$other->company_id)->assertNotFound();
        $post('group:'.$this->fw->company_id)->assertSessionHas('success');
        $foreign = MaintenanceWindow::create(['starts_at' => now(), 'ends_at' => now()->addHour(), 'reason' => 'fleet']);
        $this->get(route('maintenance.index'))->assertOk()->assertDontSee('Whole fleet');
        $this->post(route('maintenance.end', $foreign->id))->assertNotFound();
        $this->post(route('maintenance.store'), ['target' => 'unit:'.$this->fw->id, 'hours' => 999, 'reason' => 'x'])->assertSessionHasErrors('hours');
        $this->post(route('maintenance.store'), ['target' => 'unit:'.$this->fw->id, 'hours' => 1, 'starts_at' => '2020-01-01T00:00', 'reason' => 'x'])->assertSessionHasErrors('starts_at');
        foreach (['user', 'readonly'] as $role) {
            $this->actingAs($this->user($role, $this->fw->company_id));
            $post('unit:'.$this->fw->id)->assertForbidden();
            $this->post(route('firewall.vpn-expected', $this->fw), [])->assertForbidden();
        }
    }

    public function test_a_peer_chosen_by_address_is_found_by_its_key_after_an_update(): void
    {
        $e = VpnExpectation::create(['firewall_id' => $this->fw->id, 'kind' => 'wireguard', 'peer' => 'wg1|203.0.113.7', 'label' => 'old', 'minimum' => 1]);
        $vpn = ['peers' => [['id' => 'wg1|'.str_repeat('A', 43).'=', 'name' => 'Branch', 'tunnel' => 'wg1', 'endpoint' => '203.0.113.7:51820', 'state' => 'connected', 'last_handshake' => null]]];
        $this->assertNull(DurgAlertRules::vpnDown($e, $vpn, now()));
        $this->assertSame(['wg1|'.str_repeat('A', 43).'=', 'Branch'], [$e->fresh()->peer, $e->fresh()->label]);
    }
}
