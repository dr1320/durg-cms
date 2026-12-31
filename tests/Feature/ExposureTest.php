<?php

namespace Tests\Feature;

use App\Jobs\FleetBlockJob;
use App\Jobs\PullFirewallConfigBackupJob;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Firewall;
use App\Models\FirewallIpBlock;
use App\Models\FirewallSummary;
use App\Models\FleetBlock;
use App\Models\UnitExposure;
use App\Models\User;
use App\Services\ConfigNormalizer;
use App\Services\ExposureScore;
use App\Services\ExposureService;
use App\Services\VulnerabilityIntel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/* DURG-CMS 3.3: exposure score, signed vulnerability packs, blocks for a group or the fleet */
class ExposureTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $xml;

    private User $admin;

    private array $calls = [];

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->dir = sys_get_temp_dir().'/exposure-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/pack', 0700, true);
        mkdir($this->dir.'/app', 0700, true);
        $this->app->useStoragePath($this->dir);
        config(['app.url' => 'https://192.0.2.100', 'view.compiled' => $this->dir]);
        $this->xml = file_get_contents(base_path('tests/Fixtures/durgfw-config.xml'));
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'admin']);
        Http::fake(function ($r) {
            $p = parse_url($r->url(), PHP_URL_PATH);
            if ($this->down) {
                return Http::response('', 503);
            }
            if (str_ends_with($p, 'firmware/info')) {
                return Http::response(['package' => [['name' => 'php85', 'version' => '8.5.11', 'installed' => '1'], ['name' => 'openssl', 'version' => '3.0.18_1,1', 'installed' => '1'],
                    ['name' => 'curl', 'version' => '8.17.0', 'installed' => '1'], ['name' => 'nginx', 'version' => '1.0', 'installed' => '0'], ['name' => '<b>', 'version' => '1']], 'plugin' => []]);
            }
            if (str_contains($p, 'durgcms/block')) {
                $this->calls[] = parse_url($r->url(), PHP_URL_HOST).' '.basename($p).' '.$r->data()['address'];

                return Http::response(['status' => 'ok']);
            }

            return Http::response($this->xml);
        });
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function unit(string $name, string $ip, string $group = 'Example', array $features = ['block']): Firewall
    {
        $fw = Firewall::create(['name' => $name, 'netgate_id' => $name, 'url' => 'https://'.$ip, 'api_key' => 'k', 'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => Company::firstOrCreate(['name' => $group])->id]);
        $fw->update(['blocks_on_unit' => true]);
        FirewallSummary::create(['firewall_id' => $fw->id, 'source' => 'summary', 'data' => ['features' => $features], 'collected_at' => now()]);

        return $fw;
    }

    private function score(string $xml): array
    {
        return app(ExposureScore::class)->score(app(ConfigNormalizer::class)->normalize($xml));
    }

    private function rule(string $fields): string
    {
        return str_replace('</rules>', '<rule uuid="40000000-0000-4000-8000-0000000000aa"><enabled>1</enabled><action>pass</action><interface>wan</interface>'.$fields.'<description>Hole</description></rule></rules>', $this->xml);
    }

    public function test_the_score_is_repeatable_and_every_point_has_a_reason(): void
    {
        $a = $this->score($this->xml);
        $this->assertSame($a, $this->score($this->xml));
        $this->assertSame($a['score'], array_sum(array_column($a['findings'], 'points')));
        $this->assertEqualsCanonicalizing(['forwards', 'ids-off', 'bogons'], array_column($a['findings'], 'key'));
        foreach ($a['findings'] as $f) {
            $this->assertNotSame('', $f['reason']);
            $this->assertNotSame('', $f['remedy']);
        }
        $keys = fn (string $x) => array_column($this->score($x)['findings'], 'key');
        $this->assertContains('any-any', $keys($this->rule('<source_net>any</source_net>')));
        $this->assertContains('management', $keys($this->rule('<source_net>any</source_net><destination_net>wanip</destination_net><destination_port>443</destination_port>')));
        $this->assertNotContains('management', $keys($this->rule('<source_net>any</source_net><destination_net>198.51.100.9</destination_net><destination_port>443</destination_port>')));
        $this->assertNotContains('management', $keys($this->rule('<source_net>durg_cms</source_net><destination_net>wanip</destination_net><destination_port>443</destination_port>')));
        $this->assertNotContains('any-any', $keys(str_replace('<enabled>1</enabled><action>pass</action><interface>wan', '<enabled>0</enabled><action>pass</action><interface>wan', $this->rule(''))));
        $this->assertNotContains('any-any', $keys(str_replace('<interface>wan</interface><source_net>', '<interface>lan</interface><source_net>', $this->rule('<source_net>any</source_net>'))));
        $this->assertContains('risky-forward', $keys(str_replace('<local-port>443</local-port>', '<local-port>3389</local-port>', $this->xml)));
        $this->assertContains('gui-http', $keys(str_replace('<protocol>https</protocol>', '<protocol>http</protocol>', $this->xml)));
        $this->assertContains('ssh-password', $keys(str_replace('<passwordauth>0', '<enabled>enabled</enabled><passwordauth>1', $this->xml)));
        $this->assertContains('no-remote-log', $keys(str_replace('<destination uuid="70000000-0000-4000-8000-000000000001"><enabled>1', '<destination uuid="70000000-0000-4000-8000-000000000001"><enabled>0', $this->xml)));
        $this->assertContains('admin-otp', $keys(str_replace('<otp_seed>SECRETOTPSEED</otp_seed>', '', $this->xml)));
        $this->assertStringNotContainsString('SECRET', json_encode($a));
        // a backup sets the score
        $fw = $this->unit('fw1', '192.0.2.11');
        (new PullFirewallConfigBackupJob($fw->id))->handle();
        $this->assertSame($a['score'], UnitExposure::firstOrFail()->score);
        $this->actingAs($this->admin)->get(route('exposure.show', $fw->id))->assertOk()->assertSee('Intrusion detection is off');
        $this->get(route('exposure.index'))->assertOk()->assertSee('fw1')->assertSee('No vulnerability pack');
    }

    /** a pack made with the script that ships with DURG-CMS */
    private function pack(string $created = '2026-12-30T10:00:00Z', ?callable $spoil = null, string $key = 'sign.key'): string
    {
        $d = $this->dir.'/pack';
        array_map('unlink', glob("$d/*"));
        $v = fn (string $vid, string $name, string $range, string $cve, string $more = '') => "<vuln vid=\"{$vid}-0000-4000-8000-000000000000\"><topic>{$name} -- problem</topic>{$more}<affects><package><name>{$name}</name><range>{$range}</range></package></affects><references><cvename>{$cve}</cvename></references></vuln>";
        file_put_contents("$d/vuln.xml", '<?xml version="1.0"?><!DOCTYPE vuxml PUBLIC "-//vuxml.org//DTD VuXML 1.1//EN" "http://vuxml.example/vuxml-11.dtd"><vuxml xmlns="http://www.vuxml.org/apps/vuxml-1">'."\n"
            .$v('00000001', 'curl', '<ge>8.0</ge><lt>8.18.0</lt>', 'CVE-2026-0001')."\n".$v('00000002', 'php85', '<lt>8.5.12</lt>', 'CVE-2026-0002')."\n".$v('00000003', 'openssl', '<lt>3.0.18_1,1</lt>', 'CVE-2026-0003')
            .$v('00000004', 'openssl', '<le>3.0.18_1,1</le>', 'CVE-2026-0004').$v('00000005', 'curl', '<lt>9</lt>', 'CVE-2026-0005', '<cancelled/>').$v('00000006', 'nginx', '<lt>9</lt>', 'CVE-2026-0006').'</vuxml>');
        file_put_contents("$d/kev.json", json_encode(['vulnerabilities' => [['cveID' => 'CVE-2026-0002', 'knownRansomwareCampaignUse' => 'Known'], ['cveID' => 'CVE-1999-0001']]]));
        file_put_contents("$d/epss.csv", "#model_version:x\ncve,epss,percentile\nCVE-2026-0001,0.9,0.99\nCVE-2026-0004,0.012,0.5\nCVE-2026-0002,0.3,0.9\n");
        file_put_contents("$d/INTEL-INFO", "created={$created}\n");
        if (! is_file($this->dir.'/'.$key)) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 3072]), $pem);
            file_put_contents($this->dir.'/'.$key, $pem);
        }
        $out = $this->dir.'/'.bin2hex(random_bytes(4)).'.tgz';
        (new Process(['sh', base_path('scripts/durg-intelpack.sh'), 'sign', $d, $this->dir.'/'.$key, $out]))->mustRun();
        if ($spoil) {
            $spoil($d);
            (new Process(array_merge(['tar', '-czf', $out, '-C', $d], array_map('basename', glob("$d/*")))))->mustRun();
        }

        return $out;
    }

    private function pub(): string
    {
        return openssl_pkey_get_details(openssl_pkey_get_private(file_get_contents($this->dir.'/sign.key')))['key'];
    }

    public function test_only_a_signed_and_newer_pack_is_accepted(): void
    {
        $this->travelTo('2026-12-31 12:00:00');
        $intel = app(VulnerabilityIntel::class);
        $good = $this->pack();
        $refused = function (string $file, string $why) use ($intel) {
            try {
                $intel->import($file);
                $this->fail("accepted: {$why}");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($why, $e->getMessage());
            }
        };
        $refused($good, 'No signing key');
        file_put_contents($this->dir.'/pub', $this->pub());
        $this->artisan('durg:intel', ['action' => 'key', 'file' => $this->dir.'/sign.key'])->assertFailed();        // a private key
        $this->artisan('durg:intel', ['action' => 'key', 'file' => $this->dir.'/pub'])->assertSuccessful();

        $refused($this->pack(spoil: fn ($d) => unlink("$d/SHA256SUMS.sig")), 'not signed');
        $refused($this->pack(spoil: fn ($d) => file_put_contents("$d/vuln.xml", '<vuxml/>')), 'does not match the signed');
        $refused($this->pack(spoil: fn ($d) => file_put_contents("$d/SHA256SUMS", 'x')), 'signature does not match');
        $refused($this->pack(key: 'other.key'), 'signature does not match');
        $refused($this->pack(spoil: fn ($d) => file_put_contents("$d/evil.sh", 'x')), 'something else');
        $refused($this->pack(spoil: function ($d) {
            unlink("$d/epss.csv");
            symlink('/etc/passwd', "$d/epss.csv");
        }), 'something else');
        $refused($this->pack('2027-06-01T00:00:00Z'), 'future');
        $this->assertNull($intel->info());

        $this->artisan('durg:intel', ['action' => 'import', 'file' => $good])->assertSuccessful();
        $refused($this->pack('2026-12-01T10:00:00Z'), 'older than the one in use');
        $intel = app(VulnerabilityIntel::class);
        $this->assertSame([5, 1], [$intel->info()['advisories'], $intel->info()['kev']]);
        $this->assertFalse($intel->stale());
        $this->travel(40)->days();
        $this->assertTrue($intel->stale());
        $this->actingAs($this->admin)->get(route('exposure.index'))->assertSee('It is old');
    }

    public function test_packages_are_matched_and_ordered_by_use_and_probability(): void
    {
        $this->travelTo('2026-12-31 12:00:00');
        $this->pack();
        $intel = app(VulnerabilityIntel::class);
        $intel->installKey($this->pub());
        $intel->import($this->pack());
        $fw = $this->unit('fw1', '192.0.2.11');
        $this->artisan('durg:exposure')->assertSuccessful();
        $x = UnitExposure::firstOrFail();
        $this->assertSame(['curl' => '8.17.0', 'openssl' => '3.0.18_1,1', 'php85' => '8.5.11'], $x->packages);
        $this->assertSame([['php85', true], ['curl', false], ['openssl', false]], array_map(fn ($v) => [$v['package'], $v['kev']], $x->vulnerabilities));
        $this->assertTrue($x->vulnerabilities[0]['ransomware']);
        $this->assertSame(['CVE-2026-0004'], $x->vulnerabilities[2]['cves']);
        $before = $x->score;
        app(ExposureService::class)->score($fw);
        $this->assertSame($before, UnitExposure::first()->score);
        $this->actingAs($this->admin)->get(route('exposure.show', $fw->id))->assertOk()->assertSee('exploited, ransomware')->assertSee('EPSS 90.0 %');
        $other = User::create(['name' => 'o', 'email' => 'o@example.test', 'password' => 'password', 'role' => 'admin', 'company_id' => Company::create(['name' => 'Other'])->id]);
        $this->actingAs($other)->get(route('exposure.show', $fw->id))->assertNotFound();
        $this->get(route('exposure.index'))->assertOk()->assertDontSee('fw1');
    }

    public function test_a_fleet_block_acts_at_once_and_is_reviewed_afterwards(): void
    {
        $a = $this->unit('a', '192.0.2.11');
        $b = $this->unit('b', '192.0.2.12', 'Second');
        $go = fn (array $more = [], ?User $u = null) => $this->actingAs($u ?? $this->admin)->post(route('exposure.blocks.store'), $more + ['ip' => '203.0.113.66', 'target' => 'fleet', 'hours' => 24, 'reason' => 'attack on the VPN', 'phrase' => 'BLOCK ON 2 FIREWALLS']);
        $this->actingAs($this->admin)->get(route('exposure.blocks'))->assertOk()->assertSee('BLOCK ON 2 FIREWALLS');
        $go(['phrase' => 'BLOCK ON 3 FIREWALLS'])->assertSessionHas('error');
        $go(['ip' => '192.0.2.12'])->assertSessionHas('error');         // another managed unit
        $go(['ip' => '192.0.2.100'])->assertSessionHas('error');        // DURG-CMS
        $go(['ip' => '127.0.0.1'])->assertSessionHas('error');
        $go(['reason' => ''])->assertSessionHasErrors('reason');
        config(['durg-security.ip_block.never' => ['203.0.113.0/24']]);
        $go()->assertSessionHas('error');
        config(['durg-security.ip_block.never' => []]);
        $this->assertSame([], $this->calls);

        $go()->assertSessionHas('success');
        $this->assertSame(['192.0.2.11 add 203.0.113.66', '192.0.2.12 add 203.0.113.66'], $this->calls);
        $this->assertSame(2, FirewallIpBlock::active()->count());
        $go()->assertSessionHas('error');                               // twice
        $this->get(route('changes.index'))->assertSee('attack on the VPN');
        $this->post(route('changes.review', Approval::firstOrFail()))->assertSessionHas('success');

        // a group administrator: the own group only
        $g = User::create(['name' => 'g', 'email' => 'g@example.test', 'password' => 'password', 'role' => 'admin', 'company_id' => $b->company_id]);
        $go(['ip' => '203.0.113.67'], $g)->assertSessionHas('error');
        $go(['ip' => '203.0.113.67', 'target' => 'group:'.$a->company_id, 'phrase' => 'BLOCK ON 1 FIREWALL'], $g)->assertSessionHas('error');
        $go(['ip' => '203.0.113.67', 'target' => 'group:'.$b->company_id, 'phrase' => 'BLOCK ON 1 FIREWALL'], $g)->assertSessionHas('success');
        $this->post(route('exposure.blocks.remove', 1))->assertNotFound();
        $op = User::create(['name' => 'u', 'email' => 'u@example.test', 'password' => 'password', 'role' => 'user', 'company_id' => $b->company_id]);
        $go([], $op)->assertForbidden();

        // released everywhere; a unit that does not answer is tried again
        $this->calls = [];
        $this->down = true;
        $this->actingAs($this->admin)->post(route('exposure.blocks.remove', 1))->assertSessionHas('success');
        $this->assertSame(3, FirewallIpBlock::active()->count());
        $this->down = false;
        $this->artisan('durg:ip-blocks');
        $this->assertSame(['192.0.2.11 remove 203.0.113.66', '192.0.2.12 remove 203.0.113.66'], $this->calls);
        $this->assertSame(1, FirewallIpBlock::active()->count());
    }

    public function test_a_released_block_is_not_set_by_a_late_job(): void
    {
        Queue::fake();
        $fw = $this->unit('a', '192.0.2.11');
        $this->actingAs($this->admin)->post(route('exposure.blocks.store'), ['ip' => '203.0.113.70', 'target' => 'fleet', 'hours' => 1, 'reason' => 'attack on the VPN', 'phrase' => 'BLOCK ON 1 FIREWALL']);
        Queue::assertPushed(FleetBlockJob::class, 1);
        $b = FleetBlock::firstOrFail();
        $this->post(route('exposure.blocks.remove', $b));
        app()->call([new FleetBlockJob($b->id, $fw->id, $this->admin->id), 'handle']);
        $this->assertSame([], $this->calls);
    }
}
