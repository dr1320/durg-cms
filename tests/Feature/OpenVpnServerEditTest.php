<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Firewall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/* Add, edit and delete an OpenVPN server on a DURG-FW unit (api/openvpn/instances, api/core/service) */
class OpenVpnServerEditTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '0b3f1c5e-7a52-4d3e-9a10-2f6f0c9d1e77';

    private Firewall $fw;

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $company = Company::create(['name' => 'Example']);
        $this->fw = Firewall::create(['name' => 'fw', 'netgate_id' => 'fw-ovpn', 'url' => 'https://192.0.2.11', 'api_key' => 'k',
            'api_secret' => 's', 'os_type' => 'durgfw', 'company_id' => $company->id]);
        $this->actingAs($this->user('admin'));
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => $role.'@example.test', 'password' => 'password', 'role' => $role]);
    }

    /** option field as the unit returns it */
    private function opts(array $labels, array $selected): array
    {
        $o = [];
        foreach ($labels as $k => $v) {
            $o[$k] = ['value' => $v, 'selected' => in_array((string) $k, $selected, true) ? 1 : 0];
        }

        return $o;
    }

    private function server(array $over = []): array
    {
        $list = fn (string ...$v) => $this->opts(array_combine($v, $v), $v);

        return $over + [
            'vpnid' => '3', 'enabled' => '1', 'description' => 'Office VPN', 'port' => '1195', 'local' => '', 'server' => '198.51.100.0/24',
            'server_ipv6' => '', 'maxclients' => '20', 'reneg-sec' => '', 'keepalive_interval' => '', 'keepalive_timeout' => '',
            'username_as_common_name' => '0', 'register_dns' => '0', 'password' => 'never-shown', 'tun_mtu' => '1400',
            'role' => $this->opts(['client' => 'Client', 'server' => 'Server'], ['server']),
            'proto' => $this->opts(['udp' => 'UDP', 'tcp' => 'TCP'], ['tcp']),
            'dev_type' => $this->opts(['tun' => 'TUN', 'tap' => 'TAP'], ['tun']),
            'topology' => $this->opts(['net30' => 'net30', 'subnet' => 'subnet'], ['subnet']),
            'verb' => $this->opts(['0', '1 (Normal)', '2 (Normal)', '3 (Normal)'], ['3']),
            'cert' => $this->opts(['' => 'None', 'aaa111' => 'Old cert', 'bbb222' => 'VPN cert'], ['bbb222']),
            'data-ciphers' => $this->opts(['AES-128-GCM' => 'AES-128-GCM', 'AES-256-GCM' => 'AES-256-GCM', 'AES-256-CBC' => 'AES-256-CBC'], ['AES-128-GCM', 'AES-256-GCM']),
            'authmode' => $this->opts(['Local Database' => 'Local Database'], ['Local Database']),
            'push_route' => $list('203.0.113.0/25', '203.0.113.128/25'),
            'dns_servers' => ['' => ['value' => '', 'selected' => 1]],
        ];
    }

    /** what a browser submits for the unchanged instance */
    private function input(array $over = []): array
    {
        return $over + ['enabled' => '1', 'description' => 'Office VPN', 'port' => '1195', 'local' => '', 'server' => '198.51.100.0/24',
            'server_ipv6' => '', 'maxclients' => '20', 'reneg-sec' => '', 'keepalive_interval' => '', 'keepalive_timeout' => '',
            'proto' => 'tcp', 'dev_type' => 'tun', 'topology' => 'subnet', 'verb' => '3', 'cert' => 'bbb222',
            'data-ciphers' => ['AES-128-GCM', 'AES-256-GCM'], 'authmode' => ['Local Database'],
            'push_route' => "203.0.113.128/25\r\n203.0.113.0/25", 'dns_servers' => ''];
    }

    private function unit(array $answers = [], ?array $instance = null): void
    {
        Http::fake(function (ApiRequest $r) use ($answers, $instance) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($r->method() === 'POST') {
                $this->calls[] = [$path, $r->data()];
            }
            foreach ($answers as $part => $answer) {
                if (str_contains($path, $part)) {
                    return is_int($answer) ? Http::response(['message' => 'Forbidden'], $answer) : Http::response($answer);
                }
            }

            return Http::response(match (true) {
                str_contains($path, '/instances/get') => ['instance' => $instance ?? $this->server()],
                str_contains($path, '/instances/search') => ['rows' => []],
                str_contains($path, '/instances/set') => ['result' => 'saved'],
                str_contains($path, '/instances/add') => ['result' => 'saved', 'uuid' => self::ID],
                str_contains($path, '/instances/del') => ['result' => 'deleted'],
                str_contains($path, '/core/service/') => ['result' => 'ok'],
                default => [],
            });
        });
    }

    private function base(string $rest = ''): string
    {
        return '/firewall/fw-ovpn/vpn/openvpn/server'.$rest;
    }

    private function paths(): array
    {
        return array_map(fn ($c) => preg_replace('#^/api/#', '', str_replace(self::ID, 'ID', $c[0])), $this->calls);
    }

    public function test_the_edit_page_shows_the_values_of_the_unit(): void
    {
        $this->unit();
        $r = $this->get($this->base('/'.self::ID.'/edit'))->assertOk();
        $r->assertSee('value="1195"', false)->assertSee('value="198.51.100.0/24"', false)->assertSee('value="Office VPN"', false);
        $html = preg_replace('/\s+/', ' ', $r->getContent());
        foreach (['tcp', 'bbb222', 'AES-128-GCM', 'AES-256-GCM', 'Local Database'] as $v) {
            $this->assertMatchesRegularExpression('/<option value="'.preg_quote($v, '/').'" selected/', $html);
        }
        $this->assertDoesNotMatchRegularExpression('/<option value="(udp|aaa111|AES-256-CBC)" selected/', $html);
        $this->assertStringContainsString("203.0.113.0/25\n203.0.113.128/25</textarea>", $r->getContent());
        $r->assertDontSee('never-shown');
    }

    public function test_only_changed_settings_are_sent_and_only_this_server_restarts(): void
    {
        $this->unit();
        $this->put($this->base('/'.self::ID), $this->input(['port' => '1196', 'authmode' => null, 'dns_servers' => "192.0.2.53\n192.0.2.54"]))
            ->assertRedirect(route('vpn.openvpn.servers', $this->fw))->assertSessionHas('success');
        $this->assertSame(['openvpn/instances/set/ID', 'core/service/restart/openvpn/ID'], $this->paths());
        $this->assertSame(['instance' => ['port' => '1196', 'authmode' => '', 'dns_servers' => '192.0.2.53,192.0.2.54']], $this->calls[0][1]);
    }

    public function test_nothing_is_written_or_restarted_without_a_change(): void
    {
        $this->unit();
        $this->put($this->base('/'.self::ID), $this->input())->assertSessionHas('success');
        $this->assertSame([], $this->calls);
    }

    public function test_a_new_description_does_not_disconnect_users(): void
    {
        $this->unit();
        $this->put($this->base('/'.self::ID), $this->input(['description' => 'New']))->assertSessionHas('success');
        $this->assertSame(['openvpn/instances/set/ID'], $this->paths());
    }

    public function test_a_refused_change_is_reported_and_the_input_kept(): void
    {
        $this->unit(['/instances/set' => ['result' => 'failed', 'validations' => ['instance.server' => 'Please specify a valid network segment.']]]);
        $edit = $this->base('/'.self::ID.'/edit');
        $this->from($edit)->put($this->base('/'.self::ID), $this->input(['server' => 'wrong', 'enabled' => null]) + [])->assertRedirect($edit);
        $this->assertStringContainsString('server: Please specify a valid network segment.', session('error'));
        $html = $this->get($edit)->assertSee('value="wrong"', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="enabled"[^>]*checked/', $html);
    }

    public function test_a_disabled_server_is_stopped_first_and_started_again_when_saving_fails(): void
    {
        $this->unit();
        $this->put($this->base('/'.self::ID), $this->input(['enabled' => null]))->assertSessionHas('success');
        $this->assertSame(['core/service/stop/openvpn/ID', 'openvpn/instances/set/ID'], $this->paths());
        $this->assertSame(['instance' => ['enabled' => '0']], $this->calls[1][1]);
    }

    public function test_a_server_starts_again_when_disabling_it_fails(): void
    {
        $this->unit(['/instances/set' => ['result' => 'failed']]);
        $this->put($this->base('/'.self::ID), $this->input(['enabled' => null]))->assertSessionHas('error');
        $this->assertSame(['core/service/stop/openvpn/ID', 'openvpn/instances/set/ID', 'core/service/restart/openvpn/ID'], $this->paths());
    }

    public function test_a_failed_restart_is_not_reported_as_success(): void
    {
        $this->unit(['/core/service/restart' => 403]);
        $this->put($this->base('/'.self::ID), $this->input(['port' => '1196']))->assertSessionMissing('success');
        $this->assertStringContainsString('it was not restarted', session('error'));
    }

    public function test_unknown_ids_and_clients_are_never_written(): void
    {
        $this->unit(['/instances/get' => []]);
        $this->put($this->base('/'.self::ID), $this->input())->assertSessionHas('error');
        $this->put($this->base('/not-an-id'), $this->input())->assertSessionHas('error');
        $this->get($this->base('/'.self::ID.'/edit'))->assertRedirect(route('vpn.openvpn.servers', $this->fw))->assertSessionHas('error');
        $this->assertSame([], $this->calls);
    }

    public function test_a_client_instance_is_refused(): void
    {
        $this->unit([], $this->server(['role' => $this->opts(['client' => 'Client', 'server' => 'Server'], ['client'])]));
        $this->put($this->base('/'.self::ID), $this->input(['port' => '1']))->assertSessionHas('error');
        $this->assertSame([], $this->calls);
    }

    public function test_a_new_server_is_added_and_started(): void
    {
        $this->unit();
        $this->get($this->base('/create'))->assertOk()->assertSee('VPN cert');
        $this->post($this->base(), $this->input(['port' => '1197']))->assertSessionHas('success');
        $this->assertSame(['openvpn/instances/add', 'core/service/restart/openvpn/ID'], $this->paths());
        $this->assertSame(['port' => '1197', 'role' => 'server', 'vpnid' => ''], $this->calls[0][1]['instance']);
    }

    public function test_delete_stops_the_server_first(): void
    {
        $this->unit();
        $this->delete($this->base('/'.self::ID))->assertSessionHas('success');
        $this->assertSame(['core/service/stop/openvpn/ID', 'openvpn/instances/del/ID'], $this->paths());
    }

    public function test_nothing_is_deleted_when_the_server_cannot_be_stopped(): void
    {
        $this->unit(['/core/service/stop' => 403]);
        $this->delete($this->base('/'.self::ID))->assertSessionHas('error');
        $this->assertSame(['core/service/stop/openvpn/ID'], $this->paths());
    }

    public function test_read_only_users_cannot_save(): void
    {
        $this->unit();
        $this->actingAs($this->user('readonly'))->put($this->base('/'.self::ID), $this->input(['port' => '1']));
        $this->assertSame([], $this->calls);
    }
}
