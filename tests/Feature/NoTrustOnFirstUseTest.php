<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\User;
use App\Services\FirewallHttpOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/* DURG-CMS 3.1: a certificate a firewall presents is never pinned automatically (no trust-on-first-use) */
class NoTrustOnFirstUseTest extends TestCase
{
    use RefreshDatabase;

    private function unpinned(): Firewall
    {
        return Firewall::create(['company_id' => Company::create(['name' => 'T'])->id, 'name' => 'Unpinned', 'os_type' => 'durgfw',
            'netgate_id' => 'unpinned-01', 'url' => 'https://192.0.2.15', 'auth_method' => 'basic',
            'api_key' => str_repeat('k', 40), 'api_secret' => str_repeat('s', 40), 'tls_public_key_pin' => null]);
    }

    public function test_tofu_helpers_are_gone(): void
    {
        $this->assertFalse(method_exists(FirewallHttpOptions::class, 'fetchPinFromUrl'));
        $this->assertFalse(method_exists(FirewallHttpOptions::class, 'requiresPin'));
    }

    public function test_unpinned_firewall_uses_ca_verification(): void
    {
        $o = FirewallHttpOptions::get(null, 'https://192.0.2.15');
        $this->assertNotFalse($o['verify']);
        $this->assertArrayNotHasKey('curl', $o);
    }

    public function test_status_job_never_pins_and_explains_why(): void
    {
        $fw = $this->unpinned();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 60: SSL certificate problem: self-signed certificate'));
        \App\Jobs\CheckFirewallStatusJob::dispatchSync($fw);
        $this->assertNull($fw->fresh()->tls_public_key_pin);
        $st = Cache::get('firewall_status_' . $fw->id);
        $this->assertFalse($st['online']);
        $this->assertStringContainsString('Import its enrollment file', $st['error']);
    }

    public function test_old_auto_enroll_migration_does_nothing(): void
    {
        $fw = $this->unpinned();
        Http::fake();
        (require database_path('migrations/2026_09_10_000002_auto_enroll_unpinned_firewall_certificates.php'))->up();
        $this->assertNull($fw->fresh()->tls_public_key_pin);
        Http::assertNothingSent();
    }

    public function test_add_firewall_does_not_pin_a_presented_certificate(): void
    {
        $admin = User::create(['name' => 'A', 'email' => 'a@example.test', 'password' => 'Lab-Only-Passw0rd!', 'role' => 'admin']);
        Http::fake(['*' => Http::response(['data' => ['netgate_id' => 'new-01']])]);
        $this->actingAs($admin)->post('/firewalls', ['company_id' => Company::create(['name' => 'C'])->id, 'name' => 'New FW',
            'url' => 'https://192.0.2.16', 'auth_method' => 'basic', 'api_key' => str_repeat('k', 40), 'api_secret' => str_repeat('s', 40)]);
        $fw = Firewall::where('name', 'New FW')->first();
        $this->assertNotNull($fw);
        $this->assertNull($fw->tls_public_key_pin);
    }
}
