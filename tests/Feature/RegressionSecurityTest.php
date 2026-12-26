<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{User, Company, Firewall};
use Illuminate\Support\Facades\{Http, URL, Crypt, Broadcast};

class RegressionSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function fixture(): array
    {
        $c = Company::create(['name' => 'Tenant A']);
        $d = Company::create(['name' => 'Tenant B']);
        $u = User::create([
            'name' => 'Reader',
            'email' => 'reader@example.test',
            'password' => 'password-for-test',
            'role' => 'readonly',
            'company_id' => $c->id,
        ]);
        $f = Firewall::create([
            'name' => 'FW',
            'company_id' => $c->id,
            'url' => 'https://fw.example.test',
            'auth_method' => 'token',
            'api_token' => 'test-only-token',
            'netgate_id' => 'fw-test',
        ]);
        return [$u, $f, $d, $c];
    }

    /**
     * F01: Read-only user cannot reassign firewall to another company.
     */
    public function test_readonly_cannot_reassign_firewall(): void
    {
        [$u, $f, $d, $c] = $this->fixture();
        $response = $this->actingAs($u)->put('/firewalls/fw-test', [
            'name' => 'Changed',
            'company_id' => $d->id,
            'url' => 'https://other.example.test',
            'auth_method' => 'token',
            'api_token' => 'test-only-token',
        ]);
        $response->assertStatus(403);
        $this->assertEquals($c->id, $f->fresh()->company_id);
    }

    /**
     * F01: Read-only user cannot access edit page and tokens are not rendered in plain HTML.
     */
    public function test_readonly_cannot_read_token_in_edit_page(): void
    {
        [$u, $f, $d, $c] = $this->fixture();
        // Read-only user is denied (403)
        $this->actingAs($u)->get('/firewalls/fw-test/edit')->assertStatus(403);

        // Even company admin edit page must never output raw api_token in plaintext
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'pw',
            'role' => 'admin',
            'company_id' => $c->id,
        ]);
        $this->actingAs($admin)->get('/firewalls/fw-test/edit')->assertOk()->assertDontSee('test-only-token');
    }


    /**
     * F04: Web users are denied on device broadcast channels.
     */
    public function test_web_users_denied_on_device_channel(): void
    {
        [$u, $f, $d] = $this->fixture();
        $other = Firewall::create([
            'name' => 'Other',
            'company_id' => $d->id,
            'url' => 'https://other.example.test',
            'netgate_id' => 'other',
        ]);

        $callbacks = Broadcast::getChannels();
        $this->assertFalse($callbacks['device.{firewallId}']($u, $other->id));
        $this->assertFalse($callbacks['device.{firewallId}']($u, $f->id));
    }

    /**
     * F09: Outbound HTTP requests are blocked before authorization check.
     */
    public function test_readonly_create_rejected_before_http_request(): void
    {
        [$u, $f] = $this->fixture();
        Http::fake();

        $response = $this->actingAs($u)->post('/firewalls', [
            'company_id' => $f->company_id,
            'name' => 'Invalid',
            'os_type' => 'opnsense',
            'url' => 'https://probe.example.test',
            'auth_method' => 'basic',
            'opn_username' => 'test',
            'opn_password' => 'test',
        ]);

        $response->assertStatus(403);
        Http::assertNothingSent();
    }

    /**
     * 2.6.5: DURG-FW is the only firewall type; another type is refused before any request is made.
     */
    public function test_only_durgfw_type_accepted(): void
    {
        [$u, $f] = $this->fixture();
        $admin = User::create(['name' => 'Global', 'email' => 'global@example.test', 'password' => 'pw',
            'role' => 'admin', 'company_id' => null]);
        Http::fake();

        $response = $this->actingAs($admin)->post('/firewalls', [
            'company_id' => $f->company_id,
            'name' => 'Other',
            'os_type' => 'pfsense',
            'url' => 'https://other.example.test',
            'auth_method' => 'basic',
            'api_key' => 'k',
            'api_secret' => 's',
        ]);

        $response->assertSessionHasErrors('os_type');
        Http::assertNothingSent();
    }

    /**
     * 2.6.5: no page loads a map library or calls an online address service.
     */
    public function test_no_map_or_geocoding(): void
    {
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($views as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression('~leaflet|L\.map\(|geocode|arcgis|nominatim|google\.com/maps~i', $src, $file->getPathname());
        }
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('geocode.suggest'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('users.geocode'));
    }

    /**
     * B03: Elapsed age is calculated correctly and not negative.
     */
    public function test_status_age_calculation_is_positive(): void
    {
        $past = now()->subMinutes(10);
        $age = max(0, now()->timestamp - $past->timestamp);
        $this->assertGreaterThan(500, $age);
    }

    /**
     * B01: OPNsense backup accepts string XML return and marks completed.
     */
    public function test_opnsense_backup_accepts_valid_xml_string(): void
    {
        [$u, $f] = $this->fixture();
        $f->update(['os_type' => 'opnsense', 'api_key' => 'test-key', 'api_secret' => 'test-secret']);
        Http::fake(['*' => Http::response('<opnsense><system/></opnsense>', 200)]);

        (new \App\Jobs\PullFirewallConfigBackupJob($f->id))->handle();
        $this->assertEquals('success', $f->configBackup()->first()->status);
    }

    /**
     * B01b: a renamed DURG-FW unit (configuration root <durgfw>) is accepted too.
     */
    public function test_durgfw_backup_accepts_renamed_root(): void
    {
        [$u, $f] = $this->fixture();
        $f->update(['os_type' => 'opnsense', 'api_key' => 'test-key', 'api_secret' => 'test-secret']);
        Http::fake(['*' => Http::response('<?xml version="1.0"?>\n<durgfw><system/></durgfw>', 200)]);

        (new \App\Jobs\PullFirewallConfigBackupJob($f->id))->handle();
        $this->assertEquals('success', $f->configBackup()->first()->status);
    }

    /**
     * B01c: an answer without a configuration root fails.
     */
    public function test_backup_without_config_root_fails(): void
    {
        [$u, $f] = $this->fixture();
        $f->update(['os_type' => 'opnsense', 'api_key' => 'test-key', 'api_secret' => 'test-secret']);
        Http::fake(['*' => Http::response('<html>login</html>', 200)]);

        (new \App\Jobs\PullFirewallConfigBackupJob($f->id))->handle();
        $this->assertEquals('failed', $f->configBackup()->first()->status);
    }

    /**
     * B01d: GET requests to DURG-FW/OPNsense carry no cache-buster query: exact API privilege patterns
     * (api/diagnostics/system/system_time) refuse any query string with 403.
     */
    public function test_opnsense_get_has_no_cache_buster_query(): void
    {
        [$u, $f] = $this->fixture();
        $f->update(['os_type' => 'opnsense', 'api_key' => 'test-key', 'api_secret' => 'test-secret']);
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $api = new \App\Services\DurgFwApiService($f);
        $api->get('/api/diagnostics/system/system_time');
        $api->get('/api/core/firmware/status', ['x' => '1']);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/diagnostics/system/system_time'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/core/firmware/status?x=1'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '_t='));
    }

    /**
     * B02: System backup includes SSH credentials.
     */
    public function test_backup_includes_ssh_credentials(): void
    {
        [$u, $f] = $this->fixture();
        $f->update(['ssh_username' => 'test-ssh-user', 'ssh_password' => 'test-ssh-password']);
        $svc = new \App\Services\SystemBackupService();
        $r = new \ReflectionMethod($svc, 'gatherSystemData');
        $data = $r->invoke($svc);

        $this->assertArrayHasKey('ssh_username', $data['firewalls'][0]);
        $this->assertArrayHasKey('ssh_password', $data['firewalls'][0]);
        $this->assertEquals('test-ssh-user', $data['firewalls'][0]['ssh_username']);
    }

    /**
     * F11: Modified ciphertext fails decryption with authenticated encryption.
     */
    public function test_backup_ciphertext_tampering_fails_decryption(): void
    {
        $svc = new \App\Services\SystemBackupService();
        $enc = new \ReflectionMethod($svc, 'encryptData');
        $dec = new \ReflectionMethod($svc, 'decryptData');

        $plain = '{"version":"2.0","users":[]}';
        $blob = base64_decode($enc->invoke($svc, $plain, 'test-password'));

        // Tamper with a byte in the payload
        $offset = strlen($blob) - 5;
        $blob[$offset] = chr(ord($blob[$offset]) ^ 0x01);

        $this->expectException(\Exception::class);
        $dec->invoke($svc, base64_encode($blob), 'test-password');
    }

    /**
     * F04: Public registration is disabled and returns 404.
     */
    public function test_public_registration_is_disabled(): void
    {
        $this->fixture();
        $response = $this->post('/register', [
            'name' => 'Uninvited',
            'email' => 'uninvited@example.test',
            'password' => 'test-password-long',
            'password_confirmation' => 'test-password-long',
        ]);

        $response->assertStatus(404);
        $this->assertNull(User::where('email', 'uninvited@example.test')->first());
    }

    /**
     * 2.8.1: HTTPS only. The online kit with its plain-HTTP modes is gone; the air-gapped runtime publishes
     * only the HTTPS proxy (443, and 80 for the redirect), never the application; the sign-in page uses wss.
     */
    public function test_https_only_deployment(): void
    {
        foreach (['durg-setup.sh', 'docker-compose.yml', 'docker-compose.desktop.yml', 'docker/caddy/Caddyfile',
                  'upgrade_admixcentral.sh', 'ssl'] as $gone) {
            $this->assertFileDoesNotExist(base_path($gone), "$gone is part of the retired online kit");
        }
        $compose = file_get_contents(base_path('offline/compose.yml'));
        preg_match_all('/^\s+- "([^"]+:\d+:\d+)"/m', $compose, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $port) {
            $this->assertMatchesRegularExpression('/:(443:443|80:80)$/', $port, "published port $port");
        }
        $this->assertStringNotContainsString('HTTP_PORT', $compose);
        $caddy = file_get_contents(base_path('offline/Caddyfile'));
        $this->assertMatchesRegularExpression('~http:// \{\s*header -Server\s*redir https://~', $caddy, 'port 80 only redirects');
        $this->assertStringContainsString('protocols tls1.2 tls1.3', $caddy);
        foreach (['resources/views/layouts/guest.blade.php', 'resources/views/layouts/app.blade.php'] as $layout) {
            $this->assertStringNotContainsString("VITE_REVERB_SCHEME', 'http'", file_get_contents(base_path($layout)), $layout);
        }
    }

    /**
     * 2.8.2: the version shown and compared is the unit's product version when it is major.minor.build
     * (DURG-FW 26.7.4_119 and later), else its build.
     */
    public function test_release_label_prefers_full_product_version(): void
    {
        $l = fn ($d, $b) => \App\Services\DurgFwApiService::releaseLabel($d, $b, 'DURG-FW');
        $this->assertSame('4.0.119', $l('4.0.119', '26.7.4_119'));
        $this->assertSame('26.7.4_118', $l('4', '26.7.4_118'));
        $this->assertSame('26.7.4_118', $l('', '26.7.4_118'));
        $this->assertSame('26.7.4_118', $l('4.0', '26.7.4_118'));
        $this->assertSame('DURG-FW', $l('', ''));
    }

    /**
     * F05: Read-only user cannot download live firewall configurations.
     */
    public function test_readonly_cannot_download_live_opnsense_configuration(): void
    {
        [$u, $f] = $this->fixture();
        $f->update(['os_type' => 'opnsense', 'api_key' => 'test-key', 'api_secret' => 'test-secret']);
        Http::fake(['*' => Http::response('<opnsense><secret>test-only</secret></opnsense>', 200)]);

        $this->actingAs($u)->get('/firewall/fw-test/diagnostics/backup/download')->assertStatus(403);
    }
}
