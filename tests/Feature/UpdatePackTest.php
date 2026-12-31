<?php

namespace Tests\Feature;

use App\Jobs\PushUpdatePackJob;
use App\Models\Company;
use App\Models\Firewall;
use App\Models\UpdatePack;
use App\Models\UpdatePackPush;
use App\Models\User;
use App\Services\DurgUpdatePackStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * DURG-CMS 3.2: the fleet update channel - signature packs and offline firmware update packs: import checks,
 * push in pieces, install status (firmware across a reboot), access.
 */
class UpdatePackTest extends TestCase
{
    use RefreshDatabase;

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->work = sys_get_temp_dir() . '/updpack-test-' . getmypid() . '-' . bin2hex(random_bytes(3));
        mkdir($this->work, 0700, true);
        $this->app->useStoragePath($this->work . '/storage');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->work]))->run();
        parent::tearDown();
    }

    private function tar(string $dir, bool $gz): string
    {
        $out = $this->work . '/pack-' . bin2hex(random_bytes(3)) . ($gz ? '.tgz' : '.tar');
        (new Process(['tar', $gz ? '-czf' : '-cf', $out, '-C', $dir, '.']))->mustRun();
        return $out;
    }

    /** a signature pack as durg-sigpack.sh makes it */
    private function sigpack(bool $withSums = true, bool $evil = false, int $pad = 0): string
    {
        $p = $this->work . '/s-' . bin2hex(random_bytes(3));
        mkdir("$p/suricata", 0700, true);
        file_put_contents("$p/suricata/a.rules", 'alert tcp any any -> any any (msg:"x"; sid:1;)' . "\n");
        if ($pad) {
            file_put_contents("$p/suricata/blob.dat", random_bytes($pad));   // does not compress
        }
        file_put_contents("$p/PACK-INFO", "kit=2026-11-16.46\ncreated=2026-12-04T01:00:00Z\nsuricata_rules=53096\nclamav_main_signatures=3287027\nclamav_daily_signatures=355838\nclamav_daily_version=28200\nabuse_token=SECRET\n");
        if ($withSums) {
            file_put_contents("$p/SHA256SUMS", hash_file('sha256', "$p/suricata/a.rules") . "  suricata/a.rules\n");
        }
        if ($evil) {
            symlink('/etc/passwd', "$p/link");
        }
        return $this->tar($p, true);
    }

    /** a firmware update pack as durg-updatepack.sh makes it */
    private function fwpack(array $info = [], bool $sigs = true, ?string $extra = null): string
    {
        $p = $this->work . '/f-' . bin2hex(random_bytes(3));
        mkdir("$p/sets", 0700, true);
        foreach (['base-26.7.4-amd64.txz', 'kernel-26.7.4-amd64.txz', 'packages-26.7.4-amd64.tar'] as $s) {
            file_put_contents("$p/sets/$s", random_bytes(1024));
            if ($sigs) {
                file_put_contents("$p/sets/$s.sig", "SIGNATURE\nx\nCERT\ny\nEND\n");
            }
        }
        if ($extra) {
            file_put_contents("$p/$extra", 'x');
        }
        $info += ['product' => 'DURG-FW', 'core_release' => '26.7.4_129', 'product_version' => '4.0.29', 'set_release' => '26.7.4',
            'arch' => 'amd64', 'abi' => 'FreeBSD:15:amd64', 'created' => '2026-12-04T09:00:00Z'];
        file_put_contents("$p/UPDATE-INFO", implode("\n", array_map(fn ($k, $v) => "$k=$v", array_keys($info), $info)) . "\n");
        file_put_contents("$p/SHA256SUMS", "00  UPDATE-INFO\n");
        file_put_contents("$p/SHA256SUMS.sig", 'sig');
        return $this->tar($p, false);
    }

    private function fw(Company $c, string $tier = 'manage', string $ip = '192.0.2.1'): Firewall
    {
        return Firewall::create(['name' => "FW-$ip", 'netgate_id' => "fw-$ip", 'url' => "https://$ip", 'api_key' => 'k',
            'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $c->id, 'durg_tier' => $tier]);
    }

    public function test_signature_import_checks_the_pack_and_keeps_pack_info_without_secrets(): void
    {
        $file = $this->sigpack();
        $this->artisan('durg:pack-import', ['kind' => 'signatures', 'file' => $file, '--sha256' => hash_file('sha256', $file)])->assertSuccessful();
        $pack = UpdatePack::sole();
        $this->assertSame('signatures', $pack->kind);
        $this->assertFileExists($pack->path());
        $this->assertSame('53096', $pack->info['suricata_rules']);
        $this->assertArrayNotHasKey('abuse_token', $pack->info);
        $this->assertStringContainsString('3,642,865 antivirus signatures', $pack->summary());

        $this->artisan('durg:pack-import', ['kind' => 'signatures', 'file' => $file])->assertSuccessful();
        $this->assertSame(1, UpdatePack::count(), 'the same pack is stored once');
        $this->artisan('durg:pack-import', ['kind' => 'signatures', 'file' => $file, '--sha256' => str_repeat('0', 64)])->assertFailed();
        $this->artisan('durg:pack-import', ['kind' => 'bogus', 'file' => $file])->assertFailed();
    }

    public function test_signature_import_refuses_packs_without_sums_with_links_or_not_tar(): void
    {
        $store = new DurgUpdatePackStore();
        foreach ([$this->sigpack(withSums: false), $this->sigpack(evil: true)] as $bad) {
            try {
                $store->import('signatures', $bad, 'x.tgz');
                $this->fail('accepted ' . $bad);
            } catch (\RuntimeException $e) {
                $this->assertMatchesRegularExpression('/SHA256SUMS|links/', $e->getMessage());
            }
        }
        file_put_contents($this->work . '/junk.tgz', 'not a tar');
        $this->expectException(\RuntimeException::class);
        $store->import('signatures', $this->work . '/junk.tgz', 'junk.tgz');
    }

    public function test_firmware_import_needs_signed_sets_and_only_known_files(): void
    {
        $store = new DurgUpdatePackStore();
        $pack = $store->import('firmware', $this->fwpack(), 'DURG-FW-26.7.4_129-update-amd64.tar');
        $this->assertSame('26.7.4_129', $pack->target());
        $this->assertSame('1', $pack->info['signed']);
        $this->assertStringContainsString('DURG-FW 4.0.29', $pack->summary());

        $cases = [
            [$this->fwpack(sigs: false), '/signature/'],
            [$this->fwpack(extra: 'evil.sh'), '/Unexpected file/'],
            [$this->fwpack(['product' => 'Other']), '/does not name DURG-FW/'],
            [$this->sigpack(), '/not a readable tar|Unexpected file/'],
        ];
        foreach ($cases as [$file, $re]) {
            try {
                $store->import('firmware', $file, 'x.tar');
                $this->fail('accepted ' . $file);
            } catch (\RuntimeException $e) {
                $this->assertMatchesRegularExpression($re, $e->getMessage());
            }
        }
    }

    public function test_stdin_import_moves_the_file_into_place_and_checks_the_expected_sha(): void
    {
        $store = new DurgUpdatePackStore();
        $dir = UpdatePack::dir('firmware');
        @mkdir($dir, 0750, true);

        $bad = tempnam($dir, '.incoming-');
        copy($this->fwpack(), $bad);
        try {
            $store->import('firmware', $bad, 'fw.tar', 'test', true, str_repeat('0', 64));
            $this->fail('accepted a pack with the wrong SHA-256');
        } catch (\RuntimeException $e) {
            $this->assertMatchesRegularExpression('/SHA-256 does not match/', $e->getMessage());
        }
        $this->assertSame(0, UpdatePack::count());

        $tmp = tempnam($dir, '.incoming-');
        copy($this->fwpack(), $tmp);
        $sha = hash_file('sha256', $tmp);
        $pack = $store->import('firmware', $tmp, 'fw.tar', 'test', true, strtoupper($sha));
        $this->assertFileDoesNotExist($tmp);                  // renamed, not copied: one copy on disk
        $this->assertSame($sha, hash_file('sha256', $pack->path()));
    }

    public function test_signature_push_sends_pieces_then_follows_the_install(): void
    {
        Queue::fake();
        $pack = (new DurgUpdatePackStore())->import('signatures', $this->sigpack(pad: 5 * 1048576), 'big.tgz');   // two pieces of 4 MB
        $fw = $this->fw(Company::create(['name' => 'A']));
        $push = UpdatePackPush::create(['update_pack_id' => $pack->id, 'firewall_id' => $fw->id, 'state' => 'queued']);

        $received = '';
        $state = 'installing';
        Http::fake(function (Request $r) use (&$received, &$state, $pack) {
            return match (parse_url($r->url(), PHP_URL_PATH)) {
                '/api/durgcms/sigpack/begin' => Http::response(['status' => 'ok', 'id' => str_repeat('a', 32)]),
                '/api/durgcms/sigpack/chunk' => (function () use ($r, &$received) {
                    $received .= base64_decode($r['data']);
                    return Http::response(['status' => 'ok']);
                })(),
                '/api/durgcms/sigpack/finish' => Http::response(['status' => hash('sha256', $received) === $pack->sha256 ? 'ok' : 'failed']),
                '/api/durgcms/sigpack/status' => Http::response(['status' => 'ok', 'state' => $state, 'output' => 'sigload: installed']),
                default => Http::response('unexpected', 500),
            };
        });

        (new PushUpdatePackJob($push->id))->handle();
        $push->refresh();
        $this->assertSame('installing', $push->state);
        $this->assertSame($pack->size, $push->sent);
        $this->assertSame(2, $push->next_chunk);
        Queue::assertPushed(PushUpdatePackJob::class, fn ($j) => $j->pushId === $push->id);

        (new PushUpdatePackJob($push->id))->handle();
        $this->assertSame('installing', $push->fresh()->state, 'still installing: checked again later');

        $state = 'installed';
        (new PushUpdatePackJob($push->id))->handle();
        $this->assertSame('installed', $push->fresh()->state);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/sigpack/status?id=' . str_repeat('a', 32)));
    }

    public function test_firmware_push_stages_survives_the_reboot_and_confirms_the_release(): void
    {
        Queue::fake();
        $pack = (new DurgUpdatePackStore())->import('firmware', $this->fwpack(), 'fw.tar');
        $fw = $this->fw(Company::create(['name' => 'A']));
        $push = UpdatePackPush::create(['update_pack_id' => $pack->id, 'firewall_id' => $fw->id, 'state' => 'queued', 'reboot' => true]);

        $phase = 'installing';
        $finish = null;
        Http::fake(function (Request $r) use (&$phase, &$finish) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($phase === 'down' && $path === '/api/durgcms/fwupdate/status') {
                throw new ConnectionException('Connection refused');
            }
            return match ($path) {
                '/api/durgcms/fwupdate/begin' => Http::response(['status' => 'ok', 'id' => str_repeat('b', 32)]),
                '/api/durgcms/fwupdate/chunk' => Http::response(['status' => 'ok']),
                '/api/durgcms/fwupdate/finish' => (function () use ($r, &$finish) {
                    $finish = $r->data();
                    return Http::response(['status' => 'ok', 'state' => 'installing']);
                })(),
                '/api/durgcms/fwupdate/status' => Http::response(['status' => 'ok', 'state' => $phase === 'back' ? 'rebooting' : $phase,
                    'installed' => ['core_release' => $phase === 'back' ? '26.7.4_129' : '26.7.4_128'], 'output' => 'staged 26.7.4_129']),
                default => Http::response('unexpected ' . $path, 500),
            };
        });

        (new PushUpdatePackJob($push->id))->handle();                      // begin, piece, finish
        $this->assertSame('installing', $push->fresh()->state);
        $this->assertSame(1, $finish['reboot']);
        $this->assertSame(0, $finish['force']);

        $phase = 'rebooting';
        (new PushUpdatePackJob($push->id))->handle();
        $this->assertSame('rebooting', $push->fresh()->state);

        $phase = 'down';                                                    // the unit restarts
        (new PushUpdatePackJob($push->id))->handle();
        $this->assertSame('rebooting', $push->fresh()->state, 'no answer during the reboot is not a failure');
        $this->assertStringContainsString('Waiting for the unit', $push->fresh()->message);

        $phase = 'back';                                                    // it reports the new release
        (new PushUpdatePackJob($push->id))->handle();
        $this->assertSame('installed', $push->fresh()->state);
    }

    public function test_a_reinstall_is_installed_only_when_the_unit_says_so_after_its_reboot(): void
    {
        Queue::fake();
        $pack = (new DurgUpdatePackStore())->import('firmware', $this->fwpack(), 'fw.tar');
        $fw = $this->fw(Company::create(['name' => 'A']));
        $push = UpdatePackPush::create(['update_pack_id' => $pack->id, 'firewall_id' => $fw->id, 'state' => 'queued',
            'reboot' => true, 'force' => true]);
        $phase = 'installing';
        Http::fake(function (Request $r) use (&$phase) {
            return match (parse_url($r->url(), PHP_URL_PATH)) {
                '/api/durgcms/fwupdate/begin' => Http::response(['status' => 'ok', 'id' => str_repeat('c', 32)]),
                '/api/durgcms/fwupdate/chunk', '/api/durgcms/fwupdate/finish' => Http::response(['status' => 'ok']),
                // the same release before and after: build 129 reinstalling 26.7.4_129
                '/api/durgcms/fwupdate/status' => Http::response(['status' => 'ok', 'state' => $phase,
                    'installed' => ['core_release' => '26.7.4_129'], 'output' => 'staged 26.7.4_129; rebooting']),
            };
        });
        (new PushUpdatePackJob($push->id))->handle();
        $phase = 'rebooting';
        (new PushUpdatePackJob($push->id))->handle();
        (new PushUpdatePackJob($push->id))->handle();
        $this->assertSame('rebooting', $push->fresh()->state, 'the matching release alone does not prove a reinstall');
        $phase = 'installed';
        (new PushUpdatePackJob($push->id))->handle();
        $this->assertSame('installed', $push->fresh()->state);
    }

    public function test_push_failure_and_monitor_tier_are_reported(): void
    {
        $pack = (new DurgUpdatePackStore())->import('signatures', $this->sigpack(), 'p.tgz');
        $c = Company::create(['name' => 'A']);
        $mon = UpdatePackPush::create(['update_pack_id' => $pack->id, 'firewall_id' => $this->fw($c, 'monitor', '192.0.2.2')->id, 'state' => 'queued']);
        $bad = UpdatePackPush::create(['update_pack_id' => $pack->id, 'firewall_id' => $this->fw($c)->id, 'state' => 'queued']);
        Http::fake(['https://192.0.2.1/api/durgcms/sigpack/begin' => Http::response(['status' => 'failed', 'message' => 'another signature pack upload is in progress'])]);

        (new PushUpdatePackJob($mon->id))->handle();
        (new PushUpdatePackJob($bad->id))->handle();
        $this->assertSame('failed', $mon->fresh()->state);
        $this->assertStringContainsString('monitor tier', $mon->fresh()->message);
        $this->assertSame('failed', $bad->fresh()->state);
        $this->assertStringContainsString('in progress', $bad->fresh()->message);
    }

    public function test_only_global_admins_push_and_the_scope_is_respected(): void
    {
        Queue::fake();
        $sig = (new DurgUpdatePackStore())->import('signatures', $this->sigpack(), 'p.tgz');
        $fwp = (new DurgUpdatePackStore())->import('firmware', $this->fwpack(), 'fw.tar');
        $a = Company::create(['name' => 'A']);
        $b = Company::create(['name' => 'B']);
        $fa = $this->fw($a);
        $this->fw($b, 'manage', '192.0.2.3');
        $this->fw($b, 'monitor', '192.0.2.4');

        $this->actingAs(User::factory()->create(['role' => 'admin', 'company_id' => $a->id]))
            ->post(route('updates.push', ['signatures', $sig]), ['scope' => 'all'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'readonly']))->get(route('updates.index', 'firmware'))->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin', 'company_id' => null]);
        $this->actingAs($admin)->get(route('updates.index', 'signatures'))->assertOk()->assertSee('p.tgz')->assertDontSee('fw.tar');
        $this->actingAs($admin)->get(route('updates.index', 'firmware'))->assertOk()->assertSee('fw.tar')->assertSee('Reboot when staged');
        $this->actingAs($admin)->get('/updates/other')->assertNotFound();
        $this->actingAs($admin)->post(route('updates.push', ['firmware', $sig]), ['scope' => 'all'])->assertNotFound();

        $this->actingAs($admin)->post(route('updates.push', ['signatures', $sig]), ['scope' => 'company', 'company_id' => $b->id])
            ->assertRedirect(route('updates.index', 'signatures'));
        $this->assertSame(1, UpdatePackPush::count(), 'company B: the monitor-tier unit is skipped');

        $fa->forceFill(['is_lab' => true])->save();      // 3.3: other units get firmware through a campaign
        $this->actingAs($admin)->post(route('updates.push', ['firmware', $fwp]), ['scope' => 'units', 'units' => [0, $fa->id], 'reboot' => 1]);
        $p = UpdatePackPush::where('firewall_id', $fa->id)->sole();
        $this->assertTrue($p->reboot);
        $this->assertFalse($p->force);
        $this->actingAs($admin)->post(route('updates.push', ['signatures', $sig]), ['scope' => 'units', 'units' => [$fa->id]]);
        $this->assertSame(1, UpdatePackPush::where('firewall_id', $fa->id)->count(), 'one update at a time per unit');
        Queue::assertPushed(PushUpdatePackJob::class, 2);

        $this->actingAs($admin)->delete(route('updates.destroy', ['firmware', $fwp]))->assertSessionHasErrors();
        UpdatePackPush::query()->update(['state' => 'installed']);
        $this->actingAs($admin)->delete(route('updates.destroy', ['firmware', $fwp]))->assertRedirect();
        $this->assertSame(1, UpdatePack::count());
    }
}
