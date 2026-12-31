<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Firewall;
use App\Services\FirewallApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Switching a NAT rule on or off sends only the switch; the other settings of the rule stay on the unit. */
class NatSwitchTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '0f9f1c52-6c0e-4b57-9d0c-0d7a2f3b4c5d';

    public static function kinds(): array
    {
        // method, controller on the unit, value in the call that turns a rule off
        return [
            'port forward' => ['updateNatPortForward', 'd_nat', '1'],
            'outbound' => ['updateNatOutboundRule', 'source_nat', '0'],
            '1:1' => ['updateNatOneToOneRule', 'one_to_one', '0'],
        ];
    }

    private function switchOff(string $method, string $api, string $answer): void
    {
        $company = Company::create(['name' => 'Example']);
        $fw = Firewall::create(['name' => 'unit', 'netgate_id' => 'nat-switch', 'url' => 'https://192.0.2.11', 'api_key' => 'k',
            'api_secret' => 's', 'os_type' => 'opnsense', 'company_id' => $company->id, 'is_online' => true]);
        Http::fake([
            "*api/firewall/{$api}/toggleRule/*" => Http::response(['result' => $answer]),
            '*' => Http::response(['rows' => [], 'status' => 'ok']),
        ]);
        // the pages send the id with the switch
        (new FirewallApiService($fw))->{$method}(self::ID, ['disabled' => true, 'id' => self::ID]);
    }

    #[DataProvider('kinds')]
    public function test_only_the_switch_is_sent(string $method, string $api, string $off)
    {
        $this->switchOff($method, $api, 'Disabled');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), "/api/firewall/{$api}/toggleRule/".self::ID."/{$off}"));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), "/api/firewall/{$api}/apply"));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/setRule/'));
    }

    #[DataProvider('kinds')]
    public function test_a_refused_switch_is_an_error(string $method, string $api, string $off)
    {
        $this->expectExceptionMessage('Failed to switch the NAT rule');
        $this->switchOff($method, $api, 'failed');
    }
}
