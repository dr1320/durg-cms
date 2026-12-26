<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RoutingGatewayGroupsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        $this->withoutVite();
    }

    public function test_opnsense_gateway_groups_read_only_and_rejected()
    {
        $company = Company::create(['name' => 'Acme Corp']);
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@central.test',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $fw = Firewall::create([
            'name' => 'OPNsense Firewall',
            'netgate_id' => 'fw-opn-gg',
            'url' => 'https://192.168.240.11',
            'api_key' => 'test-key',
            'api_secret' => 'test-secret',
            'os_type' => 'opnsense',
            'company_id' => $company->id,
            'is_online' => true,
        ]);

        Http::fake([
            '*api/routes/gateway/status*' => Http::response([
                'items' => [
                    [
                        'name' => 'WAN_DHCP',
                        'address' => '192.168.240.1',
                        'status' => 'none',
                        'status_translated' => 'Online',
                    ],
                ],
            ], 200),
        ]);

        // 1. Gateway Groups tab renders with OPNsense information notice and no Add button trigger
        $response = $this->actingAs($admin)->get("/firewall/{$fw->netgate_id}/system/routing?tab=gateway_groups");
        $response->assertStatus(200);
        $response->assertSee('Gateway Groups on DURG-FW are managed directly in the DURG-FW Web GUI');
        $response->assertSee('system_gateway_groups.php');
        $response->assertDontSee('@click="openGatewayGroupModal()"', false);

        // 2. Attempting to create a gateway group on OPNsense is rejected
        $resCreate = $this->actingAs($admin)->post("/firewall/{$fw->netgate_id}/system/routing/gateway-groups", [
            'name' => 'TestGroup',
            'trigger' => 'down',
            'tiers' => ['WAN_DHCP' => '1'],
        ]);
        $resCreate->assertSessionHasErrors(['error']);
        $this->assertStringContainsString('not supported via API on DURG-FW', session('errors')->first('error'));

        // 3. Attempting to update a gateway group on OPNsense is rejected
        $resUpdate = $this->actingAs($admin)->patch("/firewall/{$fw->netgate_id}/system/routing/gateway-groups/some-id", [
            'name' => 'TestGroup',
            'trigger' => 'down',
            'tiers' => ['WAN_DHCP' => '1'],
        ]);
        $resUpdate->assertSessionHasErrors(['error']);

        // 4. Attempting to delete a gateway group on OPNsense is rejected
        $resDelete = $this->actingAs($admin)->delete("/firewall/{$fw->netgate_id}/system/routing/gateway-groups/some-id");
        $resDelete->assertSessionHasErrors(['error']);
    }
}
