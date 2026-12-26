<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\User;
use App\Services\DurgEnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DURG-CMS 2.7.0: enrollment files go straight into the application (Firewalls > Import enrollment file,
 * durgctl enroll-import). The files here are made like durg-cms-enroll makes them: CMS (DER), encrypted to
 * the enrollment certificate of this DURG-CMS.
 */
class DurgEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/durg-enroll-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['CN' => 'DURG-CMS enrollment test', 'O' => 'DURG', 'OU' => 'DURG-CMS'], $key);
        $crt = openssl_csr_sign($csr, null, $key, 30);
        openssl_x509_export($crt, $pem);
        openssl_pkey_export($key, $kpem);
        file_put_contents($this->dir . '/cms-enroll.crt', $pem);
        file_put_contents($this->dir . '/cms-enroll.key', $kpem);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function record(array $over = []): string
    {
        $r = array_merge([
            'format' => 'durg-cms-enroll/1', 'site_id' => 'br37', 'site_type' => 'closed', 'hostname' => 'fw-br37',
            'product' => 'DURG-FW', 'version' => '26.7.4_118', 'mgmt_url' => 'https://10.255.0.37', 'tunnel_ip' => '10.255.0.37',
            'wg_pubkey' => '', 'pin_sha256' => str_repeat('A', 43) . '=', 'api_user' => 'durg-cms',
            'api_user_expires' => '2027-11-27', 'group_tier' => 'manage', 'airgap_audit' => 'off',
            'created' => '2026-11-27T10:00:00Z', 'key' => str_repeat('k', 40), 'secret' => str_repeat('s', 40),
        ], $over);
        return implode("\n", array_map(fn ($k, $v) => "$k=$v", array_keys($r), $r)) . "\n";
    }

    private function encrypt(string $plain, ?string $certPem = null): string
    {
        $in = tempnam($this->dir, 'in');
        $out = tempnam($this->dir, 'out');
        file_put_contents($in, $plain);
        $this->assertTrue(openssl_cms_encrypt($in, $out, $certPem ?? file_get_contents($this->dir . '/cms-enroll.crt'),
            [], OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER, OPENSSL_CIPHER_AES_256_CBC));
        $b = file_get_contents($out);
        unlink($in);
        unlink($out);
        return $b;
    }

    public function test_import_renew_replay_and_older_file(): void
    {
        $svc = new DurgEnrollmentService($this->dir);
        $company = Company::create(['name' => 'Branches']);

        $rec = $svc->read($this->encrypt($this->record()));
        [$fw, $what] = $svc->apply($rec, $company, null, 'Building 3', false, false);
        $this->assertSame('created', $what);
        $this->assertSame('br37', $fw->durg_site_id);
        $this->assertSame('manage', $fw->durg_tier);
        $this->assertSame('https://10.255.0.37', $fw->url);
        $this->assertSame('sha256//' . str_repeat('A', 43) . '=', $fw->tls_public_key_pin);
        $this->assertSame(str_repeat('k', 40), $fw->fresh()->api_key);
        $this->assertSame('2027-11-27', $fw->durg_api_user_expires->format('Y-m-d'));

        // the same file again: nothing changes
        $again = $svc->read($this->encrypt($this->record()));
        $again['_sha256'] = $rec['_sha256'];
        [, $what] = $svc->apply($again, $company, null, null, false, false);
        $this->assertSame('unchanged', $what);

        // a renewal (newer file, new key, monitor tier)
        $new = $svc->read($this->encrypt($this->record(['created' => '2026-11-28T10:00:00Z', 'key' => str_repeat('n', 40), 'group_tier' => 'monitor'])));
        [$fw2, $what] = $svc->apply($new, null, null, null, false, false);
        $this->assertSame('renewed', $what);
        $this->assertSame($fw->id, $fw2->id);
        $this->assertSame(str_repeat('n', 40), $fw2->fresh()->api_key);
        $this->assertTrue($fw2->fresh()->isMonitorTier());
        $this->assertSame(1, Firewall::count());

        // an older file (its key was replaced by the renewal) is refused
        $old = $svc->read($this->encrypt($this->record(['created' => '2026-11-27T12:00:00Z', 'key' => str_repeat('o', 40)])));
        $this->expectException(\RuntimeException::class);
        $svc->apply($old, null, null, null, false, false);
    }

    public function test_adopts_a_firewall_added_by_hand_before_2_7(): void
    {
        $svc = new DurgEnrollmentService($this->dir);
        $company = Company::create(['name' => 'Branches']);
        $old = Firewall::create(['name' => 'added by hand', 'company_id' => $company->id, 'url' => 'https://10.255.0.37',
            'os_type' => 'opnsense', 'auth_method' => 'basic', 'api_key' => 'old', 'api_secret' => 'old', 'netgate_id' => 'opn-x']);
        [$fw, $what] = $svc->apply($svc->read($this->encrypt($this->record())), null, null, null, false, false);
        $this->assertSame('renewed', $what);
        $this->assertSame($old->id, $fw->id);
        $this->assertSame('br37', $fw->fresh()->durg_site_id);
        $this->assertSame(1, Firewall::count());
    }

    public function test_rejects_foreign_plaintext_and_wrong_product(): void
    {
        $svc = new DurgEnrollmentService($this->dir);

        // encrypted to another DURG-CMS
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $c = openssl_csr_sign(openssl_csr_new(['CN' => 'other'], $k), null, $k, 30);
        openssl_x509_export($c, $otherPem);
        try {
            $svc->read($this->encrypt($this->record(), $otherPem));
            $this->fail('a file for another DURG-CMS was accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Cannot decrypt', $e->getMessage());
        }

        // plaintext record
        try {
            $svc->read($this->record());
            $this->fail('a plaintext record was accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('plaintext', $e->getMessage());
        }

        // not DURG-FW / address not the tunnel address / no pin
        foreach ([['product' => 'Other'], ['mgmt_url' => 'https://203.0.113.9'], ['pin_sha256' => '']] as $bad) {
            try {
                $svc->read($this->encrypt($this->record($bad)));
                $this->fail('accepted: ' . json_encode($bad));
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('rejected', $e->getMessage());
            }
        }
    }

    public function test_monitor_tier_firewall_is_read_only(): void
    {
        $company = Company::create(['name' => 'Branches']);
        $fw = Firewall::create(['name' => 'fw-mon', 'company_id' => $company->id, 'url' => 'https://10.255.0.40',
            'os_type' => 'opnsense', 'auth_method' => 'basic', 'api_key' => 'k', 'api_secret' => 's',
            'netgate_id' => 'durg-mon', 'durg_site_id' => 'mon1', 'durg_tier' => 'monitor']);
        $admin = User::create(['name' => 'Global', 'email' => 'global@example.test', 'password' => 'pw',
            'role' => 'admin', 'company_id' => null]);

        $this->actingAs($admin)->post("/firewall/{$fw->id}/firewall/aliases", ['name' => 'x', 'type' => 'host', 'address' => ['10.0.0.1']])
            ->assertStatus(403);
        // its DURG-CMS record (name, address) stays editable
        $this->withoutVite();
        $this->actingAs($admin)->get("/firewalls/{$fw->id}/edit")->assertOk();
    }
}
