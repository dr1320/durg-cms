<?php

namespace Tests\Feature;

use App\Jobs\PullFirewallConfigBackupJob;
use App\Models\{Company, Firewall, User};
use App\Services\{FirewallHttpOptions, FirewallApiService, DurgFwApiService};
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{File, Http, Queue};
use phpseclib3\Net\SFTP;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SecurityAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        $this->withoutVite();
        Http::preventStrayRequests();
        Queue::fake();
    }

    private function fixture(string $role = 'user'): array
    {
        $company = Company::create(['name' => 'Security test tenant']);
        $user = User::create(['name' => 'Test user', 'email' => 'security@example.test',
            'password' => 'test-password', 'role' => $role, 'company_id' => $company->id]);
        $firewall = Firewall::create(['name' => 'Test firewall', 'company_id' => $company->id,
            'url' => 'https://fw.example.test', 'netgate_id' => 'security-fw', 'os_type' => 'durgfw',
            'auth_method' => 'basic', 'api_key' => 'test-key-0123456789abcdefghijklmnopqrstuv', 'api_secret' => 'test-secret-0123456789abcdefghijklmnop']);

        return [$user, $firewall];
    }


    public function test_sad_rejects_shell_and_setkey_injection_before_outbound_request(): void
    {
        [$user] = $this->fixture();
        foreach ([
            ['src' => "'; printf PROBE; #"],
            ['proto' => "esp\nflush"],
            ['spi' => 'abc;flush'],
        ] as $attack) {
            $this->actingAs($user)->postJson('/firewall/security-fw/status/ipsec/sad/delete',
                $attack + ['src' => '192.0.2.1', 'dst' => '198.51.100.1', 'proto' => 'esp', 'spi' => 'abc'])
                ->assertUnprocessable();
        }
        Http::assertNothingSent();
    }

    public function test_readonly_cannot_modify_limiters_or_virtual_ips(): void
    {
        [$user] = $this->fixture('readonly');
        foreach (['limiters', 'virtual_ips'] as $resource) {
            $base = '/firewall/security-fw/firewall/' . $resource;
            $this->actingAs($user)->postJson($base, [])->assertForbidden();
            $this->actingAs($user)->patchJson($base . '/1', [])->assertForbidden();
            $this->actingAs($user)->deleteJson($base . '/1')->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public static function restrictedUrls(): array
    {
        return array_map(fn ($url) => [$url], [
            'https://127.0.0.1', 'https://169.254.169.254', 'https://[::1]',
            'https://[0:0:0:0:0:0:0:1]', 'https://[::ffff:127.0.0.1]',
            'https://[::ffff:169.254.169.254]', 'https://[fe90::1]', 'https://[::]',
            'https://localhost.', 'https://metadata.google.internal',
            'https://user:password@192.0.2.1', 'https://192.0.2.1?target=other', 'http://192.0.2.1',
        ]);
    }

    #[DataProvider('restrictedUrls')]
    public function test_restricted_firewall_endpoints_are_rejected_before_http(string $url): void
    {
        [$user, $firewall] = $this->fixture('admin');
        $this->actingAs($user)->postJson('/firewalls', [
            'company_id' => $firewall->company_id, 'name' => 'Probe',
            'url' => $url, 'auth_method' => 'token', 'api_token' => 'test-token',
        ])->assertUnprocessable();
        Http::assertNothingSent();
    }


    public function test_api_clients_verify_tls_and_do_not_follow_redirects(): void
    {
        [, $firewall] = $this->fixture();
        $optionsSeen = [];
        Http::fake(function ($request, $options) use (&$optionsSeen) {
            $optionsSeen[] = $options;
            return Http::response(['data' => []]);
        });
        (new FirewallApiService($firewall))->get('/status/system');
        (new DurgFwApiService($firewall))->get('/api/core/system/status');
        foreach ($optionsSeen as $options) {
            $this->assertTrue($options['verify']);
            $this->assertFalse($options['allow_redirects']);
        }
        // 2.8.0: a status call runs the DURG-FW status sequence (several requests); every one is checked above
        $this->assertGreaterThanOrEqual(2, count($optionsSeen));
    }



    public function test_tunable_description_is_encoded_as_javascript_data(): void
    {
        [$user] = $this->fixture();
        $payload = "', probe: (globalThis.ADMX_XSS_PROBE=1), tail: '";
        // 3.1: DURG-FW answers core/tunables/search_item with rows
        Http::fake(['*' => Http::response(['rows' => [[
            'uuid' => '0b6c2a6e-8d0e-4f43-9a51-1a2b3c4d5e6f', 'tunable' => 'net.example', 'value' => '1', 'descr' => $payload,
        ]], 'total' => 1, 'rowCount' => 1, 'current' => 1])]);
        $html = $this->actingAs($user)->get('/firewall/security-fw/system/advanced?tab=tunables')
            ->assertOk()->getContent();
        // 3.1: read the Alpine @click attribute directly (libxml drops attribute names that start with @)
        preg_match('/@click="([^"]*ADMX_XSS_PROBE[^"]*)"/', $html, $m);
        $expression = $m[1] ?? null;
        $this->assertNotNull($expression);
        $this->assertStringContainsString('\u0027', $expression);
        $this->assertStringNotContainsString($payload, $expression);
    }

    public function test_cross_tenant_firewall_routes_are_blocked_before_api_calls(): void
    {
        [$user] = $this->fixture();
        $other = Company::create(['name' => 'Other tenant']);
        $user->update(['company_id' => $other->id]);
        $this->actingAs($user)->get('/firewall/security-fw/status/ipsec')->assertForbidden();
        $this->actingAs($user)->postJson('/firewall/security-fw/status/ipsec/connect',
            ['type' => 'p1', 'conid' => 'con1'])->assertForbidden();
        $this->actingAs($user)->postJson('/firewall/security-fw/firewall/virtual_ips', [])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_readonly_cannot_read_smtp_or_ha_passwords_from_html(): void
    {
        [$user, $firewall] = $this->fixture('readonly');
        Http::fake(['*' => Http::response(['data' => ['password' => 'smtp-private-probe']])]);
        $this->actingAs($user)->get('/firewall/security-fw/system/advanced?tab=notifications')
            ->assertOk()->assertDontSee('smtp-private-probe');

        $firewall->update(['os_type' => 'opnsense', 'api_key' => 'key', 'api_secret' => 'secret']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake([
            '*api/core/hasync/get*' => Http::response(['hasync' => ['password' => 'ha-private-probe']]),
            '*' => Http::response(['data' => [], 'rows' => [], 'statistics' => []]),
        ]);
        $this->actingAs($user)->get('/firewall/security-fw/system/high-avail-sync')
            ->assertOk()->assertDontSee('ha-private-probe');
    }



    private function publicCertificate(): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'native-firewall.local'], $key);
        $cert = openssl_csr_sign($csr, null, $key, 1);
        openssl_x509_export($cert, $pem);

        return $pem;
    }

    public function test_native_certificate_enrollment_requires_credentials_when_trust_changes(): void
    {
        [$user, $firewall] = $this->fixture('admin');
        $firewall->update(['url' => 'https://192.0.2.1']);
        $pem = $this->publicCertificate();
        $input = ['company_id' => $firewall->company_id, 'name' => 'Updated',
            'url' => $firewall->url, 'auth_method' => 'basic', 'api_key' => 'new-key-0123456789abcdefghijklmnopqrstu'];

        // DURG-FW: a changed trust anchor needs the API secret again (it was the token for pfSense)
        $this->actingAs($user)->put('/firewalls/security-fw', $input + [
            'tls_certificate' => UploadedFile::fake()->createWithContent('firewall.crt', $pem),
        ])->assertSessionHasErrors('api_secret');
        $this->assertNull($firewall->fresh()->tls_public_key_pin);

        $this->put('/firewalls/security-fw', $input + ['api_secret' => 'new-secret-0123456789abcdefghijklmnop',
            'tls_certificate' => UploadedFile::fake()->createWithContent('firewall.crt', $pem),
        ])->assertSessionHas('success');
        $this->assertSame(FirewallHttpOptions::pinFromCertificate($pem), $firewall->fresh()->tls_public_key_pin);
        $this->assertSame('new-secret-0123456789abcdefghijklmnop', $firewall->fresh()->api_secret);
        Http::assertNothingSent();
    }

    public function test_native_certificate_is_used_for_initial_firewall_connection(): void
    {
        [$user, $firewall] = $this->fixture('admin');
        $pem = $this->publicCertificate();
        $pin = FirewallHttpOptions::pinFromCertificate($pem);
        Http::fake(function ($request, $options) use ($pin) {
            $this->assertSame($pin, $options['curl'][CURLOPT_PINNEDPUBLICKEY]);
            $this->assertFalse($options['allow_redirects']);
            return Http::response(['data' => ['netgate_id' => 'native-cert-fw']]);
        });
        $this->actingAs($user)->post('/firewalls', [
            'company_id' => $firewall->company_id, 'name' => 'Native cert firewall',
            'url' => 'https://192.0.2.1', 'auth_method' => 'basic',   // 2.8.0: API key and secret only
            'api_key' => 'test-key-0123456789abcdefghijklmnopqrstuv', 'api_secret' => 'test-secret-0123456789abcdefghijklmnop',
            'tls_certificate' => UploadedFile::fake()->createWithContent('firewall.crt', $pem),
        ])->assertSessionHas('success');
        $this->assertSame($pin, Firewall::where('name', 'Native cert firewall')->firstOrFail()->tls_public_key_pin);
    }

    public function test_invalid_certificate_or_pin_is_rejected_without_network_calls(): void
    {
        [$user, $firewall] = $this->fixture('admin');
        $base = ['company_id' => $firewall->company_id, 'name' => 'Invalid cert',
            'url' => 'https://192.0.2.1', 'auth_method' => 'basic', 'api_key' => 'test-key-0123456789abcdefghijklmnopqrstuv', 'api_secret' => 'test-secret-0123456789abcdefghijklmnop'];
        foreach (['not a certificate', '-----BEGIN PRIVATE KEY-----'] as $content) {
            $this->actingAs($user)->post('/firewalls', $base + [
                'tls_certificate' => UploadedFile::fake()->createWithContent('firewall.pem', $content),
            ])->assertSessionHasErrors('tls_certificate');
        }
        $this->post('/firewalls', $base + ['tls_public_key_pin' => '/etc/passwd'])
            ->assertSessionHasErrors('tls_public_key_pin');
        Http::assertNothingSent();
    }

    public function test_both_clients_and_opnsense_pools_enforce_the_enrolled_key(): void
    {
        [, $firewall] = $this->fixture();
        $pin = 'sha256//' . base64_encode(hash('sha256', 'test-key', true));
        $firewall->update(['tls_public_key_pin' => $pin]);
        $count = 0;
        Http::fake(function ($request, $options) use ($pin, &$count) {
            $count++;
            $this->assertSame($pin, $options['curl'][CURLOPT_PINNEDPUBLICKEY]);
            $this->assertFalse($options['verify']);
            $this->assertFalse($options['allow_redirects']);
            return Http::response(['data' => [], 'rows' => [], 'statistics' => []]);
        });
        (new FirewallApiService($firewall))->get('/status/system');
        $firewall->update(['os_type' => 'opnsense', 'api_key' => 'key', 'api_secret' => 'secret']);
        $api = new DurgFwApiService($firewall);
        $api->get('/api/core/system/status');
        $api->getInterfacesStatus();
        $this->assertGreaterThanOrEqual(4, $count);   // every request carried the pin (checked in the fake)
    }

    public function test_opnsense_pool_connection_failure_is_a_catchable_exception(): void
    {
        [, $firewall] = $this->fixture();
        $firewall->update(['os_type' => 'opnsense', 'api_key' => 'key', 'api_secret' => 'secret']);
        Http::fake(['*' => Http::failedConnection()]);
        $this->expectException(\RuntimeException::class);
        (new DurgFwApiService($firewall))->getInterfacesStatus();
    }

    public function test_firewall_errors_do_not_flash_credentials_into_the_session(): void
    {
        [$user, $firewall] = $this->fixture('admin');
        $input = ['company_id' => $firewall->company_id, 'name' => 'New firewall',
            'url' => 'https://192.0.2.1', 'auth_method' => 'basic', 'api_key' => 'private-api-probe-0123456789abcdefghij',   // 2.8.0: key and secret only
            'api_secret' => 'private-secret-probe', 'ssh_password' => 'private-ssh-probe'];
        $this->actingAs($user)->post('/firewalls', $input + ['tls_public_key_pin' => 'invalid'])
            ->assertSessionHasErrors('tls_public_key_pin')
            ->assertSessionMissing('_old_input.api_key')
            ->assertSessionMissing('_old_input.api_secret')
            ->assertSessionMissing('_old_input.ssh_password');

        Http::fake(['*' => Http::failedConnection()]);
        $this->post('/firewalls', $input)->assertSessionHas('error')
            ->assertSessionMissing('_old_input.api_key')
            ->assertSessionMissing('_old_input.api_secret')
            ->assertSessionMissing('_old_input.ssh_password');
    }

    public function test_native_certificate_enrollment_is_available_on_both_forms(): void
    {
        [$user] = $this->fixture('admin');
        // 2.7.0: certificate and pin come from the encrypted enrollment file (Import enrollment file);
        // the manual form keeps the upload form type for it
        $this->actingAs($user)->get('/firewalls/create')->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('Import enrollment file');
        $this->actingAs($user)->get('/firewalls/security-fw/edit')->assertOk()
            ->assertSee('enctype="multipart/form-data"', false);
        Http::assertNothingSent();
    }


    public function test_tunables_are_read_changed_and_applied_through_the_durg_fw_api(): void
    {
        [, $firewall] = $this->fixture();
        $seen = [];
        Http::fake(function ($request) use (&$seen) {
            $seen[] = parse_url($request->url(), PHP_URL_PATH) . ' ' . $request->body();
            return Http::response(str_contains($request->url(), 'del_item') ? ['result' => 'deleted'] : ['result' => 'saved', 'uuid' => 'x']);
        });
        $api = new FirewallApiService($firewall);
        $api->createSystemTunable(['tunable' => 'kern.ipc.maxsockbuf', 'value' => '16777216', 'descr' => 'large buffers']);
        $api->updateSystemTunable(['id' => '0b6c2a6e-8d0e-4f43-9a51-1a2b3c4d5e6f', 'tunable' => 'kern.ipc.maxsockbuf', 'value' => '8388608']);
        $api->deleteSystemTunable('0b6c2a6e-8d0e-4f43-9a51-1a2b3c4d5e6f');
        $paths = array_map(fn ($l) => strtok($l, ' '), $seen);
        $this->assertSame(['/api/core/tunables/add_item', '/api/core/tunables/reconfigure',
            '/api/core/tunables/set_item/0b6c2a6e-8d0e-4f43-9a51-1a2b3c4d5e6f', '/api/core/tunables/reconfigure',
            '/api/core/tunables/del_item/0b6c2a6e-8d0e-4f43-9a51-1a2b3c4d5e6f', '/api/core/tunables/reconfigure'], $paths);
        $this->assertStringContainsString('"sysctl":{"tunable":"kern.ipc.maxsockbuf","value":"16777216","descr":"large buffers"}', $seen[0]);
        $this->expectException(\Exception::class);
        $api->deleteSystemTunable('../../etc');
    }

    public function test_tunables_page_explains_a_refused_privilege(): void
    {
        [$user] = $this->fixture();
        Http::fake(['*' => Http::response(['status' => 403, 'message' => 'Forbidden'], 403)]);
        $this->actingAs($user)->get('/firewall/security-fw/system/advanced?tab=tunables')
            ->assertOk()->assertSee('System: Advanced: Tunables')->assertDontSee('No custom tunables found');
    }
}
