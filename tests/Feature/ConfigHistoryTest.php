<?php

namespace Tests\Feature;

use App\Jobs\PullFirewallConfigBackupJob;
use App\Models\Company;
use App\Models\ConfigBaseline;
use App\Models\ConfigDrift;
use App\Models\ConfigSnapshot;
use App\Models\Firewall;
use App\Models\FirewallAlert;
use App\Models\User;
use App\Services\ConfigSnapshotStore;
use App\Services\DurgAlertRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/* DURG-CMS 3.3: encrypted configuration history, approved baseline and drift */
class ConfigHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Firewall $fw;

    private User $admin;

    private string $xml;

    private $answer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->xml = file_get_contents(base_path('tests/Fixtures/durgfw-config.xml'));
        $this->answer = $this->xml;
        Http::fake(fn () => is_int($this->answer) ? Http::response('', $this->answer) : Http::response($this->answer));
        $this->fw = $this->unit('fw1', '192.0.2.11');
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'admin']);
    }

    private function unit(string $name, string $ip): Firewall
    {
        $c = Company::firstOrCreate(['name' => 'Example']);

        return Firewall::create(['name' => $name, 'netgate_id' => $name, 'url' => 'https://'.$ip, 'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c->id]);
    }

    private function pull(string $xml): ConfigSnapshot
    {
        $this->answer = $xml;
        $this->travel(1)->minutes();
        (new PullFirewallConfigBackupJob($this->fw->id))->handle();

        return ConfigSnapshot::where('firewall_id', $this->fw->id)->latest('id')->firstOrFail();
    }

    private function approve(ConfigSnapshot $s): void
    {
        $this->actingAs($this->admin)->post(route('firewall.configuration.baseline', [$this->fw, $s->id]), ['note' => 'commissioned'])->assertSessionHas('success');
    }

    public function test_versions_are_encrypted_and_an_identical_one_is_not_stored_again(): void
    {
        $a = $this->pull($this->xml);
        $file = Storage::disk('local')->get($a->path);
        $this->assertStringNotContainsString('durgfw', $file);
        $this->assertStringNotContainsString('SECRET', $file);
        $this->assertSame($this->xml, app(ConfigSnapshotStore::class)->read($a));

        $this->assertTrue($a->is($this->pull($this->xml)));
        $this->assertTrue($a->fresh()->last_seen_at->gt($a->taken_at));
        $this->assertFalse($a->is($this->pull(str_replace('>fw1<', '>fw2<', $this->xml))));
        $this->assertSame(2, ConfigSnapshot::count());
        $this->assertSame('success', $this->fw->configBackup()->first()->status);
    }

    public function test_a_failed_download_is_a_failed_backup_and_keeps_the_history(): void
    {
        $this->pull($this->xml);
        foreach ([500, '<html>login</html>', '<durgfw><broken></durgfw>'] as $bad) {
            $this->pull($this->xml);
            $this->answer = $bad;
            (new PullFirewallConfigBackupJob($this->fw->id))->handle();
            $this->assertSame('failed', $this->fw->configBackup()->first()->status);
        }
        $this->assertSame(1, ConfigSnapshot::count());
    }

    public function test_old_versions_are_removed_but_never_the_baseline(): void
    {
        config(['durg-config.keep' => 5]);
        $first = $this->pull($this->xml);
        $this->approve($first);
        for ($i = 0; $i < 8; $i++) {
            $this->pull(str_replace('>fw1<', ">fw1-{$i}<", $this->xml));
        }
        $this->assertSame(6, ConfigSnapshot::count());
        $this->assertNotNull($first->fresh());
        $this->assertCount(6, Storage::disk('local')->allFiles('config-snapshots'));
    }

    public function test_drift_raises_an_alert_without_values_and_a_new_baseline_ends_it(): void
    {
        $this->approve($this->pull($this->xml));
        $this->assertSame(0, ConfigDrift::first()->changes);

        $new = $this->pull(str_replace(['<port>1194</port>', 'SECRETpsk'], ['<port>1195</port>', 'SECRETother'], $this->xml));
        $d = ConfigDrift::first();
        $this->assertSame([2, ['VPN' => 2]], [$d->changes, $d->sections]);
        $a = FirewallAlert::whereNull('resolved_at')->where('rule_key', 'drift')->firstOrFail();
        $this->assertSame('warning', $a->severity);
        $this->assertContains('VPN: Staff VPN changed', $a->evidence);

        $page = $this->get(route('firewall.configuration.index', $this->fw))->assertOk()->assertSee('2 differences from the approved baseline')->assertSee('1195')->assertSee('(hidden)');
        $page->assertDontSee('SECRET');
        $this->assertStringNotContainsString('SECRET', json_encode([DB::table('config_drifts')->get(), DB::table('firewall_alerts')->get(), DB::table('config_snapshots')->get()]));

        $this->approve($new);
        $this->assertSame(0, ConfigDrift::first()->changes);
        $this->assertNotNull($a->fresh()->resolved_at);
        $this->assertSame(2, ConfigBaseline::count());
    }

    public function test_a_changed_user_is_a_high_alert_and_the_security_summary_does_not_clear_it(): void
    {
        $this->approve($this->pull($this->xml));
        $this->pull(str_replace('</system>', '<user uuid="10000000-0000-4000-8000-000000000009"><uid>2001</uid><name>ghost</name></user></system>', $this->xml));
        $a = FirewallAlert::where('rule_key', 'drift')->firstOrFail();
        $this->assertSame('high', $a->severity);
        app(DurgAlertRules::class)->sync($this->fw, ['alerts' => [], 'categories' => ['availability', 'health', 'lifecycle']]);
        $this->assertNull($a->fresh()->resolved_at);
    }

    public function test_the_unencrypted_copy_of_older_versions_is_imported_and_deleted(): void
    {
        $path = "firewall-backups/{$this->fw->company_id}/{$this->fw->id}/config.xml";
        Storage::disk('local')->put($path, $this->xml);
        $this->fw->configBackup()->create(['status' => 'success', 'path' => $path, 'pulled_at' => now()->subDays(3)]);
        $this->artisan('durg:config-history')->assertExitCode(0);
        Storage::disk('local')->assertMissing($path);
        $s = ConfigSnapshot::firstOrFail();
        $this->assertSame('imported', $s->reason);
        $this->assertTrue($s->taken_at->lt(now()->subDays(2)));
        $r = $this->actingAs($this->admin)->get(route('firewall.backup.download', $this->fw))->assertOk();
        $this->assertSame($this->xml, $r->getContent());
        $this->assertStringContainsString('attachment', $r->headers->get('Content-Disposition'));
    }

    public function test_files_of_deleted_firewalls_are_removed(): void
    {
        $s = $this->pull($this->xml);
        $this->fw->delete();
        $this->artisan('durg:config-history')->assertExitCode(0);
        Storage::disk('local')->assertMissing($s->path);
    }

    public function test_a_damaged_or_exchanged_file_is_noticed(): void
    {
        $a = $this->pull($this->xml);
        $b = $this->pull(str_replace('>fw1<', '>fw2<', $this->xml));
        Storage::disk('local')->put($b->path, Storage::disk('local')->get($a->path));
        $this->actingAs($this->admin)->get(route('firewall.configuration.download', [$this->fw, $b->id]))->assertRedirect()->assertSessionHas('error');
        $this->get(route('firewall.configuration.compare', [$this->fw, $a->id, $b->id]))->assertOk()->assertSee('cannot be compared');
    }

    public function test_only_global_administrators_and_only_the_units_own_versions(): void
    {
        $s = $this->pull($this->xml);
        $other = $this->unit('fw2', '192.0.2.12');
        $this->actingAs($this->admin)->get(route('firewall.configuration.download', [$other, $s->id]))->assertNotFound();
        $this->post(route('firewall.configuration.baseline', [$other, $s->id]), ['note' => 'x'])->assertNotFound();
        $this->post(route('firewall.configuration.baseline', [$this->fw, $s->id]), ['note' => ''])->assertSessionHasErrors('note');

        foreach ([['admin', $this->fw->company_id], ['user', $this->fw->company_id], ['readonly', null]] as $i => [$role, $company]) {
            $u = User::create(['name' => $role, 'email' => "u{$i}@example.test", 'password' => 'password', 'role' => $role, 'company_id' => $company]);
            $this->actingAs($u);
            foreach (['index' => [], 'download' => [$s->id], 'compare' => [$s->id, $s->id]] as $r => $p) {
                $this->get(route("firewall.configuration.{$r}", [$this->fw, ...$p]))->assertForbidden();
            }
            $this->post(route('firewall.configuration.baseline', [$this->fw, $s->id]), ['note' => 'x'])->assertForbidden();
            $this->post(route('firewall.configuration.check', $this->fw))->assertForbidden();
        }
        $this->assertSame(0, ConfigBaseline::count());
    }

    public function test_units_with_a_baseline_are_read_every_night(): void
    {
        $this->approve($this->pull($this->xml));
        $other = $this->unit('fw2', '192.0.2.12');
        $other->configBackup()->create(['status' => 'success', 'pulled_at' => now()]);
        Queue::fake();
        $this->artisan('firewalls:backup-stale-configs')->assertExitCode(0);
        Queue::assertPushed(PullFirewallConfigBackupJob::class, 1);
        Queue::assertPushed(PullFirewallConfigBackupJob::class, fn ($j) => $j->firewallId === $this->fw->id);
    }
}
