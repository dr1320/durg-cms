<?php

namespace App\Services;

use App\Models\Firewall;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

/**
 * __call() forwards every method that is not defined here to DurgFwApiService.
 *
 * @mixin DurgFwApiService
 */
class FirewallApiService
{
    protected $firewall;
    protected $baseUrl;
    protected $username;
    protected $password;
    protected $apiToken;
    protected $authMethod;
    protected ?DurgFwApiService $durgFw = null;
    protected bool $isDurgFw = false;

    /**
     * Per-request HTTP timeout in seconds.
     * Default 20s for normal checks. Set to a lower value (e.g. 5s) for
     * known-offline firewalls so they fail fast instead of blocking for ~40s.
     */
    protected int $apiTimeout = 20;

    public function setApiTimeout(int $seconds): static
    {
        $this->apiTimeout = $seconds;
        $this->durgFw->setApiTimeout($seconds);
        return $this;
    }

    public function __construct(Firewall $firewall)
    {
        // DURG-CMS 2.8.0: DURG-FW only; this class maps DURG-CMS's internal endpoint names to the DURG-FW API
        $this->firewall = $firewall;
        $this->isDurgFw = true;
        $this->durgFw = new DurgFwApiService($firewall);
        $this->baseUrl = rtrim($firewall->url, '/');
        $this->username = $firewall->api_key;
        $this->password = $firewall->api_secret;
        $this->authMethod = 'basic';
    }

    /**
     * Make a GET request to the the generic API API
     */
    public function get(string $endpoint, array $params = [])
    {
        return $this->handleDurgFwGet($endpoint, $params);
    }

    /**
     * Make a POST request to the the generic API API
     */
    public function post(string $endpoint, array $data = [])
    {
        return $this->handleDurgFwPost($endpoint, $data);
    }

    /**
     * Make a PUT request to the the generic API API
     */
    public function put(string $endpoint, array $data = [])
    {
        return $this->handleDurgFwPatch($endpoint, $data);
    }

    /**
     * Make a PATCH request to the the generic API API
     */
    public function patch(string $endpoint, array $data = [])
    {
        return $this->handleDurgFwPatch($endpoint, $data);
    }

    /**
     * Make a DELETE request to the the generic API API
     */
    public function delete(string $endpoint, array $data = [])
    {
        return $this->handleDurgFwDelete($endpoint, $data);
    }

    public function getDurgFw(): ?DurgFwApiService
    {
        return $this->durgFw;
    }

    public function __call($method, $arguments)
    {
        if (method_exists($this->durgFw, $method)) {
            return call_user_func_array([$this->durgFw, $method], $arguments);
        }
        throw new \BadMethodCallException("Method {$method} does not exist on " . get_class($this));
    }

    protected function handleDurgFwGet(string $endpoint, array $params = [])
    {
        $ep = trim($endpoint, '/');
        $ep = preg_replace('#^api/v2/#', '', $ep);

        if ($ep === 'status/system' || $ep === 'system/status') {
            return $this->durgFw->getSystemStatus();
        }
        if ($ep === 'system/version') {
            return $this->durgFw->getSystemVersion();
        }
        if ($ep === 'system/hostname') {
            return $this->durgFw->getSystemHostname();
        }
        if ($ep === 'system/api/version' || $ep === 'api/version') {
            return $this->durgFw->getApiVersion();
        }
        if (str_starts_with($ep, 'status/gateway') || str_starts_with($ep, 'routing/gateway')) {
            return $this->durgFw->getGateways();
        }
        if (str_starts_with($ep, 'status/interfaces') || $ep === 'interfaces' || $ep === 'interface') {
            return $this->durgFw->getInterfacesStatus();
        }
        if ($ep === 'services' || $ep === 'status/services' || $ep === 'services/status') {
            return $this->durgFw->getCoreServices();
        }
        if ($ep === 'status/carp') {
            return $this->durgFw->getCarpStatus();
        }
        if ($ep === 'system/hasync' || $ep === 'system/high-avail-sync') {
            return $this->durgFw->getHighAvailabilitySync();
        }
        if (str_starts_with($ep, 'routing/static_routes') || str_starts_with($ep, 'routing/static-routes') || str_starts_with($ep, 'routing/routes')) {
            return $this->durgFw->getRoutes();
        }
        if (str_starts_with($ep, 'diagnostics/activity') || str_starts_with($ep, 'diagnostics/system-activity') || str_starts_with($ep, 'diagnostics/system_activity')) {
            return $this->durgFw->getActivity();
        }
        if (str_starts_with($ep, 'diagnostics/ndp')) {
            return $this->durgFw->getNdp();
        }
        if ($ep === 'system/update' || $ep === 'system/firmware') {
            return $this->durgFw->getFirmwareStatus();
        }
        if (str_starts_with($ep, 'system/cron') || str_starts_with($ep, 'cron')) {
            return $this->durgFw->getCronJobs();
        }
        if (str_starts_with($ep, 'firewall/categories') || str_starts_with($ep, 'firewall/category')) {
            return $this->durgFw->getCategories();
        }
        if (str_starts_with($ep, 'services/dns_resolver/settings')) {
            try {
                $unbound = $this->durgFw->get('api/unbound/settings/get');
                $general = $unbound['unbound']['general'] ?? [];
                $fwd = $unbound['unbound']['forwarding'] ?? [];
                return [
                    'status' => 200,
                    'data' => [
                        'enable' => ($general['enabled'] ?? '0') === '1',
                        'port' => (int)($general['port'] ?? 53),
                        'dnssec' => ($general['dnssec'] ?? '0') === '1',
                        'forwarding' => ($fwd['enabled'] ?? '0') === '1',
                        'regdhcp' => ($general['regdhcp'] ?? '0') === '1',
                        'regdhcpstatic' => ($general['regdhcpstatic'] ?? '0') === '1',
                    ]
                ];
            } catch (\Throwable $e) {
                return ['status' => 200, 'data' => []];
            }
        }
        if (str_starts_with($ep, 'services/dns_resolver/host_overrides')) {
            try {
                $unbound = $this->durgFw->get('api/unbound/settings/get');
                $hosts = $unbound['unbound']['hosts']['host'] ?? [];
                return ['status' => 200, 'data' => array_values($hosts)];
            } catch (\Throwable $e) {
                return ['status' => 200, 'data' => []];
            }
        }
        if ($ep === 'system/package/available') {
            $info = $this->durgFw->getFirmwareInfo();
            $available = [];
            foreach (array_merge($info['plugin'] ?? [], $info['package'] ?? []) as $pkg) {
                if (empty($pkg['installed']) || (string)$pkg['installed'] === '0') {
                    $available[] = [
                        'name' => $pkg['name'] ?? '',
                        'version' => $pkg['version'] ?? '',
                        'descr' => $pkg['comment'] ?? ($pkg['descr'] ?? ''),
                        'installed' => false,
                        'locked' => !empty($pkg['locked']) && (string)$pkg['locked'] === '1',
                        'repository' => $pkg['repository'] ?? '',
                    ];
                }
            }
            return ['status' => 200, 'data' => $available];
        }
        if (str_starts_with($ep, 'system/packages') || str_starts_with($ep, 'system/package')) {
            $info = $this->durgFw->getFirmwareInfo();
            $installed = [];
            foreach (array_merge($info['plugin'] ?? [], $info['package'] ?? []) as $pkg) {
                if (!empty($pkg['installed']) && (string)$pkg['installed'] === '1') {
                    $installed[] = [
                        'name' => $pkg['name'] ?? '',
                        'version' => $pkg['version'] ?? '',
                        'descr' => $pkg['comment'] ?? ($pkg['descr'] ?? ''),
                        'installed' => true,
                        'locked' => !empty($pkg['locked']) && (string)$pkg['locked'] === '1',
                        'repository' => $pkg['repository'] ?? '',
                    ];
                }
            }
            return ['status' => 200, 'data' => $installed];
        }
        if ($ep === 'firewall/aliases') {
            return $this->durgFw->getFirewallAliases();
        }
        if ($ep === 'firewall/alias') {
            if (!empty($params['id'])) {
                return $this->durgFw->getFirewallAlias($params['id']);
            }
            return $this->durgFw->getFirewallAliases();
        }
        if ($ep === 'firewall/rules') {
            return $this->durgFw->getFirewallRules();
        }
        if ($ep === 'firewall/rule') {
            if (!empty($params['id'])) {
                return $this->durgFw->getFirewallRule($params['id']);
            }
            return $this->durgFw->getFirewallRules();
        }
        if (str_starts_with($ep, 'diagnostics/states') || str_starts_with($ep, 'firewall/states') || str_starts_with($ep, 'status/states')) {
            return $this->durgFw->getStates();
        }
        if (str_starts_with($ep, 'diagnostics/arp')) {
            return $this->durgFw->getArp();
        }
        if (str_starts_with($ep, 'vpn/wireguard/tunnels')) {
            return $this->durgFw->getWireGuardTunnels();
        }
        if (str_starts_with($ep, 'vpn/wireguard/peers')) {
            return $this->durgFw->getWireGuardPeers();
        }
        if (str_starts_with($ep, 'interfaces/lagg')) {
            return $this->durgFw->getLaggs();
        }
        if (str_starts_with($ep, 'interface/vlans') || str_starts_with($ep, 'interfaces/vlans')) {
            return $this->durgFw->getVlans();
        }
        if (str_starts_with($ep, 'firewall/virtual_ips')) {
            return $this->durgFw->getVirtualIps();
        }
        if (str_starts_with($ep, 'firewall/nat/port_forwards') || str_starts_with($ep, 'firewall/nat/port_forward')) {
            return $this->durgFw->getNatPortForwards();
        }
        if (str_starts_with($ep, 'firewall/nat/outbound/mappings') || str_starts_with($ep, 'firewall/nat/outbound/mapping')) {
            return $this->durgFw->getNatOutboundRules();
        }
        if (str_starts_with($ep, 'firewall/nat/outbound/mode')) {
            return $this->durgFw->getNatOutboundMode();
        }
        if (str_starts_with($ep, 'firewall/nat/one_to_one/mappings') || str_starts_with($ep, 'firewall/nat/one_to_one/mapping')) {
            return $this->durgFw->getNatOneToOneRules();
        }
        if (str_starts_with($ep, 'status/dhcp_server/leases')) {
            return $this->durgFw->getDhcpLeases();
        }
        if (str_starts_with($ep, 'diagnostics/backup') || str_starts_with($ep, 'system/backup') || str_starts_with($ep, 'api/v1/diagnostics/backup')) {
            return $this->durgFw->downloadBackup();
        }

        // Pass-through to underlying DURG-FW API if endpoint matches an DURG-FW path
        if (str_starts_with($endpoint, '/api/')) {
            return $this->durgFw->get($endpoint, $params);
        }

        // If the generic API-specific endpoint not supported on DURG-FW, return empty dataset gracefully
        return ['status' => 200, 'data' => []];
    }

    protected function handleDurgFwPost(string $endpoint, array $data = [])
    {
        $ep = trim($endpoint, '/');
        $ep = preg_replace('#^api/v2/#', '', $ep);

        if ($ep === 'firewall/alias') {
            return $this->durgFw->createFirewallAlias($data);
        }
        if ($ep === 'firewall/rule') {
            return $this->durgFw->createFirewallRule($data);
        }
        if ($ep === 'firewall/apply' || $ep === 'apply') {
            return $this->durgFw->applyChanges();
        }
        if (str_starts_with($ep, 'diagnostics/command_prompt')) {
            return ['status' => 200, 'data' => ['output' => 'Command prompt not supported on DURG-FW via API.']];
        }
        if ($ep === 'firewall/category') {
            return $this->durgFw->createCategory($data);
        }
        if ($ep === 'cron/job' || $ep === 'system/cron/job') {
            return $this->durgFw->createCronJob($data);
        }
        if (str_starts_with($ep, 'diagnostics/ping')) {
            return $this->durgFw->ping($data);
        }
        if (str_starts_with($ep, 'diagnostics/traceroute')) {
            return $this->durgFw->traceroute($data);
        }
        if (str_starts_with($ep, 'diagnostics/reboot') || $ep === 'system/reboot') {
            return $this->durgFw->rebootSystem();
        }
        if (str_starts_with($ep, 'vpn/wireguard/tunnel')) {
            return $this->durgFw->createWireGuardTunnel($data);
        }
        if (str_starts_with($ep, 'vpn/wireguard/peer')) {
            return $this->durgFw->createWireGuardPeer($data);
        }
        if (str_starts_with($ep, 'interfaces/lagg')) {
            return $this->durgFw->createLagg($data);
        }
        if (str_starts_with($ep, 'interface/vlan') || str_starts_with($ep, 'interfaces/vlan')) {
            return $this->durgFw->createVlan($data);
        }
        if (str_starts_with($ep, 'firewall/virtual_ip')) {
            return $this->durgFw->createVirtualIp($data);
        }
        if (str_starts_with($ep, 'firewall/nat/port_forward')) {
            return $this->durgFw->createNatPortForward($data);
        }
        if (str_starts_with($ep, 'firewall/nat/outbound/mapping')) {
            return $this->durgFw->createNatOutboundRule($data);
        }
        if (str_starts_with($ep, 'firewall/nat/one_to_one/mapping')) {
            return $this->durgFw->createNatOneToOneRule($data);
        }
        if (str_starts_with($ep, 'diagnostics/halt') || $ep === 'system/halt') {
            return $this->durgFw->haltSystem();
        }
        if (preg_match('#^services/(start|stop|restart)/([^/]+)#', $ep, $m)) {
            $action = $m[1];
            $svc = $m[2];
            if ($action === 'start') return $this->durgFw->startService($svc);
            if ($action === 'stop') return $this->durgFw->stopService($svc);
            if ($action === 'restart') return $this->durgFw->restartService($svc);
        }

        if (str_starts_with($endpoint, '/api/')) {
            return $this->durgFw->post($endpoint, $data);
        }

        throw new \BadMethodCallException("POST endpoint not supported on DURG-FW: {$endpoint}");
    }

    protected function handleDurgFwPatch(string $endpoint, array $data = [])
    {
        $ep = trim($endpoint, '/');
        $ep = preg_replace('#^api/v2/#', '', $ep);

        if ($ep === 'firewall/alias') {
            return $this->durgFw->updateFirewallAlias($data);
        }
        if ($ep === 'firewall/rule') {
            $id = $data['id'] ?? $data['tracker'] ?? 0;
            return $this->durgFw->updateFirewallRule($id, $data);
        }
        if ($ep === 'firewall/category') {
            $uuid = $data['uuid'] ?? $data['id'] ?? '';
            return $this->durgFw->updateCategory($uuid, $data);
        }
        if (str_starts_with($ep, 'firewall/nat/port_forward')) {
            $id = $data['id'] ?? ($data['uuid'] ?? '');
            return $this->durgFw->updateNatPortForward($id, $data);
        }
        if (str_starts_with($ep, 'firewall/nat/outbound/mode')) {
            return $this->durgFw->updateNatOutboundMode($data['mode'] ?? 'automatic');
        }
        if (str_starts_with($ep, 'firewall/nat/outbound/mapping')) {
            $id = $data['id'] ?? ($data['uuid'] ?? '');
            return $this->durgFw->updateNatOutboundRule($id, $data);
        }
        if (str_starts_with($ep, 'firewall/nat/one_to_one/mapping')) {
            $id = $data['id'] ?? ($data['uuid'] ?? '');
            return $this->durgFw->updateNatOneToOneRule($id, $data);
        }
        if (str_starts_with($ep, 'services/dns_resolver/settings')) {
            try {
                $payload = [
                    'unbound' => [
                        'general' => [
                            'enabled' => !empty($data['enable']) ? '1' : '0',
                            'port' => (string)($data['port'] ?? '53'),
                            'dnssec' => !empty($data['dnssec']) ? '1' : '0',
                            'regdhcp' => !empty($data['regdhcp']) ? '1' : '0',
                            'regdhcpstatic' => !empty($data['regdhcpstatic']) ? '1' : '0',
                        ],
                        'forwarding' => [
                            'enabled' => !empty($data['forwarding']) ? '1' : '0',
                        ]
                    ]
                ];
                $res = $this->durgFw->post('api/unbound/settings/set', $payload);
                $this->durgFw->post('api/unbound/service/reconfigure');
                return ['status' => 200, 'data' => $res];
            } catch (\Throwable $e) {
                return ['status' => 500, 'message' => $e->getMessage()];
            }
        }
        if ($ep === 'cron/job' || $ep === 'system/cron/job') {
            $uuid = $data['uuid'] ?? $data['id'] ?? '';
            return $this->durgFw->updateCronJob($uuid, $data);
        }

        if (str_starts_with($endpoint, '/api/')) {
            return $this->durgFw->post($endpoint, $data);
        }

        throw new \BadMethodCallException("PATCH endpoint not supported on DURG-FW: {$endpoint}");
    }

    protected function handleDurgFwDelete(string $endpoint, array $data = [])
    {
        $ep = trim($endpoint, '/');
        $ep = preg_replace('#^api/v2/#', '', $ep);

        if ($ep === 'firewall/alias') {
            return $this->durgFw->deleteFirewallAlias($data['id'] ?? '');
        }
        if ($ep === 'firewall/rule') {
            return $this->durgFw->deleteFirewallRule($data['id'] ?? 0);
        }
        if ($ep === 'firewall/category') {
            return $this->durgFw->deleteCategory($data['id'] ?? $data['uuid'] ?? '');
        }
        if (str_starts_with($ep, 'firewall/nat/port_forward')) {
            return $this->durgFw->deleteNatPortForward($data['id'] ?? ($data['uuid'] ?? ''));
        }
        if (str_starts_with($ep, 'firewall/nat/outbound/mapping')) {
            return $this->durgFw->deleteNatOutboundRule($data['id'] ?? ($data['uuid'] ?? ''));
        }
        if (str_starts_with($ep, 'firewall/nat/one_to_one/mapping')) {
            return $this->durgFw->deleteNatOneToOneRule($data['id'] ?? ($data['uuid'] ?? ''));
        }
        if ($ep === 'cron/job' || $ep === 'system/cron/job') {
            return $this->durgFw->deleteCronJob($data['id'] ?? $data['uuid'] ?? '');
        }
        if (str_starts_with($ep, 'vpn/wireguard/tunnel')) {
            return $this->durgFw->deleteWireGuardTunnel($data['id'] ?? ($data['uuid'] ?? ''));
        }
        if (str_starts_with($ep, 'vpn/wireguard/peer')) {
            return $this->durgFw->deleteWireGuardPeer($data['id'] ?? ($data['uuid'] ?? ''));
        }
        if (str_starts_with($ep, 'interfaces/lagg')) {
            return $this->durgFw->deleteLagg($data['id'] ?? ($data['uuid'] ?? ''));
        }
        if (str_starts_with($ep, 'interface/vlan') || str_starts_with($ep, 'interfaces/vlan')) {
            return $this->durgFw->deleteVlan($data['id'] ?? ($data['uuid'] ?? ''));
        }
        if (str_starts_with($ep, 'firewall/virtual_ip')) {
            return $this->durgFw->deleteVirtualIp($data['id'] ?? ($data['uuid'] ?? ''));
        }

        if (str_starts_with($endpoint, '/api/')) {
            return $this->durgFw->delete($endpoint, $data);
        }

        throw new \BadMethodCallException("DELETE endpoint not supported on DURG-FW: {$endpoint}");
    }


    /**
     * Get system status - v2 API doesn't have /system/status endpoint
     * Return basic connection test instead
     */
    /**
     * Get system status
     */
    public function getSystemStatus()
    {
        return $this->get('/status/system');
    }

    public function getSystemVersion()
    {
        return $this->get('/system/version');
    }

    public function getSystemHostname()
    {
        return $this->get('/system/hostname');
    }



    public function updateSystemHostname(array $data)
    {
        return $this->patch('/system/hostname', $data);
    }



    public function getConfigHistory()
    {
        return $this->get('/api/v2/diagnostics/config_history/revisions');
    }

    public function getSystemTimezone()
    {
        return $this->get('/system/timezone');
    }





    public function updateSystemTimezone(array $data)
    {
        return $this->patch('/system/timezone', $data);
    }

    public function getSystemDns()
    {
        return $this->get('/system/dns');
    }

    public function updateSystemDns(array $data)
    {
        return $this->patch('/system/dns', $data);
    }

    // System Advanced - Admin Access
    public function getSystemWebGui()
    {
        return $this->get('/system/webgui/settings');
    }

    public function updateSystemWebGui(array $data)
    {
        return $this->patch('/system/webgui/settings', $data);
    }

    public function getSystemSsh()
    {
        return $this->get('/services/ssh');
    }

    public function updateSystemSsh(array $data)
    {
        return $this->patch('/services/ssh', $data);
    }

    public function getSystemConsole()
    {
        return $this->get('/system/console');
    }

    public function updateSystemConsole(array $data)
    {
        return $this->patch('/system/console', $data);
    }

    // System Advanced - Firewall & NAT
    public function getSystemFirewallAdvanced()
    {
        return $this->get('/firewall/advanced_settings');
    }

    public function updateSystemFirewallAdvanced(array $data)
    {
        return $this->patch('/firewall/advanced_settings', $data);
    }

    // System Advanced - Notifications
    public function getSystemNotifications()
    {
        return $this->get('/system/notifications/email_settings');
    }

    public function updateSystemNotifications(array $data)
    {
        return $this->patch('/system/notifications/email_settings', $data);
    }

    public function getSystemNotificationsTelegram()
    {
        return $this->get('/system/notifications/telegram_settings');
    }

    public function updateSystemNotificationsTelegram(array $data)
    {
        return $this->patch('/system/notifications/telegram_settings', $data);
    }

    public function getSystemNotificationsPushover()
    {
        return $this->get('/system/notifications/pushover_settings');
    }

    public function updateSystemNotificationsPushover(array $data)
    {
        return $this->patch('/system/notifications/pushover_settings', $data);
    }

    public function getSystemNotificationsSlack()
    {
        return $this->get('/system/notifications/slack_settings');
    }

    public function updateSystemNotificationsSlack(array $data)
    {
        return $this->patch('/system/notifications/slack_settings', $data);
    }

    public function getSystemNotificationsSounds()
    {
        return $this->get('/system/notifications/sounds_settings');
    }

    public function updateSystemNotificationsSounds(array $data)
    {
        return $this->patch('/system/notifications/sounds_settings', $data);
    }

    // System Advanced - Tunables
    // 3.1: tunables on DURG-FW (core/tunables); before 3.1 the list was always empty and changes failed
    public function getSystemTunables()
    {
        return ['status' => 200, 'data' => $this->durgFw->getTunables()];
    }

    public function createSystemTunable(array $data)
    {
        return $this->durgFw->saveTunable(null, $data);
    }

    public function updateSystemTunable(array $data)
    {
        return $this->durgFw->saveTunable((string) ($data['id'] ?? ''), $data);
    }

    public function deleteSystemTunable(string $id)
    {
        return $this->durgFw->deleteTunable($id);
    }

    public function getDirtyState()
    {
        return false;
    }

    public function markSubsystemDirty(string $subsystem)
    {
        return ['status' => 200, 'message' => 'Subsystem marked dirty'];
    }

    /**
     * Generic method to apply changes for a subsystem using native the generic API PHP commands
     * and ensuring the dirty flag is cleared.
     */
    public function applySubsystemChanges(string $subsystem)
    {
        return $this->durgFw->applyChanges();
    }

    /**
     * @deprecated Use applySubsystemChanges('sysctl')
     */
    public function applySystemTunables()
    {
        return $this->applySubsystemChanges('sysctl');
    }

    /**
     * @deprecated Use markSubsystemDirty('sysctl')
     */
    public function markSysctlDirty()
    {
        return $this->markSubsystemDirty('sysctl');
    }

    // Routing - Gateways
    public function getRoutingGateways()
    {
        return $this->durgFw->getRoutingGateways();
    }

    public function createRoutingGateway(array $data)
    {
        throw new \Exception("Creating gateways via API is not supported on DURG-FW; gateways are managed via interfaces.");
    }

    public function updateRoutingGateway(array $data)
    {
        throw new \Exception("Updating gateways via API is not supported on DURG-FW.");
    }

    public function deleteRoutingGateway(string $id)
    {
        throw new \Exception("Deleting gateways via API is not supported on DURG-FW.");
    }

    // Routing - Static Routes
    public function getRoutingStaticRoutes()
    {
        return $this->durgFw->getRoutingStaticRoutes();
    }

    public function createRoutingStaticRoute(array $data)
    {
        return $this->durgFw->createRoutingStaticRoute($data);
    }

    public function updateRoutingStaticRoute(array $data)
    {
        return $this->durgFw->updateRoutingStaticRoute($data);
    }

    public function deleteRoutingStaticRoute(string $id)
    {
        return $this->durgFw->deleteRoutingStaticRoute($id);
    }

    // Routing - Gateway Groups
    public function getRoutingGatewayGroups()
    {
        return $this->durgFw->getRoutingGatewayGroups();
    }

    public function createRoutingGatewayGroup(array $data)
    {
        return $this->durgFw->createRoutingGatewayGroup($data);
    }

    public function updateRoutingGatewayGroup(array $data)
    {
        return $this->durgFw->updateRoutingGatewayGroup($data);
    }

    public function deleteRoutingGatewayGroup(string $id)
    {
        return $this->durgFw->deleteRoutingGatewayGroup($id);
    }

    // System - Package Manager
    public function getSystemPackages()
    {
        return $this->get('/system/packages');
    }

    public function getSystemAvailablePackages()
    {
        return $this->get('/system/package/available');
    }

    public function installSystemPackage(string $name)
    {
        return $this->durgFw->installPackage($name);
    }

    public function uninstallSystemPackage($id, ?string $name = null)
    {
        $pkgName = $name ?: (string)$id;
        return $this->durgFw->removePackage($pkgName);
    }

    public function reinstallSystemPackage(string $name)
    {
        return $this->durgFw->reinstallPackage($name);
    }

    public function lockSystemPackage(string $name)
    {
        return $this->durgFw->lockPackage($name);
    }

    public function unlockSystemPackage(string $name)
    {
        return $this->durgFw->unlockPackage($name);
    }

    // System - Firmware & Updates
    public function getFirmwareStatus(): array
    {
        return $this->durgFw->getFirmwareStatus();
    }

    public function getFirmwareInfo(): array
    {
        return $this->durgFw->getFirmwareInfo();
    }

    public function getFirmwareUpgradeStatus(): array
    {
        return $this->durgFw->getFirmwareUpgradeStatus();
    }

    public function checkFirmwareUpdates(): array
    {
        return $this->durgFw->checkFirmwareUpdates();
    }

    public function upgradeFirmware(): array
    {
        return $this->durgFw->upgradeFirmware();
    }

    public function auditFirmware(): array
    {
        return $this->durgFw->auditFirmware();
    }

    public function getFirmwareChangelog(string $version): array
    {
        return $this->durgFw->getFirmwareChangelog($version);
    }

    // System - User Manager - Users
    public function getSystemUsers()
    {
        return $this->durgFw->getSystemUsers();
    }

    public function createSystemUser(array $data)
    {
        return $this->durgFw->createSystemUser($data);
    }

    public function updateSystemUser(array $data)
    {
        return $this->durgFw->updateSystemUser($data);
    }

    public function deleteSystemUser(string $id)
    {
        return $this->durgFw->deleteSystemUser($id);
    }

    // System - User Manager - Groups
    public function getSystemGroups()
    {
        return $this->durgFw->getSystemGroups();
    }

    public function createSystemGroup(array $data)
    {
        return $this->durgFw->createSystemGroup($data);
    }

    public function updateSystemGroup(array $data)
    {
        return $this->durgFw->updateSystemGroup($data);
    }

    public function deleteSystemGroup(string $id)
    {
        return $this->durgFw->deleteSystemGroup($id);
    }

    // System - User Manager - Auth Servers
    public function getSystemAuthServers()
    {
        return ['status' => 200, 'data' => []];
    }

    public function createSystemAuthServer(array $data)
    {
        return $this->post('/user/auth_server', $data);
    }

    public function updateSystemAuthServer(array $data)
    {
        return $this->patch('/user/auth_server', $data);
    }

    public function deleteSystemAuthServer(string $id)
    {
        return $this->delete('/user/auth_server', ['id' => $id]);
    }


    /**
     * Get gateways status
     */
    public function getGateways()
    {
        return $this->get('/status/gateways');
    }

    /**
     * Get interfaces
     */
    public function getInterfaces()
    {
        return $this->get('/interfaces');
    }

    /**
     * Get interfaces status
     */
    /**
     * Get interfaces status
     */
    public function getInterfacesStatus()
    {
        return $this->get('/status/interfaces');
    }

    /**
     * Get available interfaces (ports)
     */
    public function getAvailableInterfaces()
    {
        return $this->get('/interface/available_interfaces');
    }

    /**
     * Create Interface (Assign)
     */
    public function createInterface(array $data)
    {
        return $this->post('/interface', $data);
    }

    /**
     * Delete Interface (Unassign)
     */
    public function deleteInterface(string $id)
    {
        return $this->delete('/interface', ['id' => $id]);
    }



    /**
     * Get firewall rules
     */
    public function getFirewallRules()
    {
        return $this->durgFw->getFirewallRules();
    }

    public function createFirewallRule(array $data)
    {
        return $this->durgFw->createFirewallRule($data);
    }

    public function updateFirewallRule($id, array $data)
    {
        return $this->durgFw->updateFirewallRule($id, $data);
    }

    public function deleteFirewallRule($id)
    {
        return $this->durgFw->deleteFirewallRule($id);
    }

    public function updateInterface(string $id, array $data)
    {
        // The API requires PATCH for updates and expects 'id' in the body
        $data['id'] = $id;
        $response = $this->patch("/interface", $data);
        // Interface changes usually require an interface reload, but often trigger filter reloads too.
        // For now, valid the generic API behavior is to mark interfaces dirty.
        $this->markSubsystemDirty('interfaces');
        return $response;
    }

    public function applyChanges()
    {
        return $this->durgFw->applyChanges();
    }

    /**
     * Get services status
     */
    public function getServices()
    {
        return $this->get('/services');
    }

    /**
     * Get NAT Port Forwards
     */
    public function getNatPortForwards()
    {
        return $this->durgFw->getNatPortForwards();
    }

    /**
     * Create NAT Port Forward
     */
    public function createNatPortForward(array $data)
    {
        return $this->durgFw->createNatPortForward($data);
    }

    /**
     * Update NAT Port Forward
     */
    public function updateNatPortForward($id, array $data)
    {
        return $this->durgFw->updateNatPortForward($id, $data);
    }

    /**
     * Delete NAT Port Forward
     */
    public function deleteNatPortForward($id)
    {
        return $this->durgFw->deleteNatPortForward($id);
    }

    /**
     * Get NAT Outbound Rules
     */
    public function getNatOutboundRules()
    {
        return $this->durgFw->getNatOutboundRules();
    }

    /**
     * Get NAT Outbound Mode
     */
    public function getNatOutboundMode()
    {
        return $this->durgFw->getNatOutboundMode();
    }

    /**
     * Update NAT Outbound Mode
     */
    public function updateNatOutboundMode(string $mode)
    {
        return $this->durgFw->updateNatOutboundMode($mode);
    }

    /**
     * Create NAT Outbound Rule
     */
    public function createNatOutboundRule(array $data)
    {
        return $this->durgFw->createNatOutboundRule($data);
    }

    /**
     * Update NAT Outbound Rule
     */
    public function updateNatOutboundRule($id, array $data)
    {
        return $this->durgFw->updateNatOutboundRule($id, $data);
    }

    /**
     * Delete NAT Outbound Rule
     */
    public function deleteNatOutboundRule($id)
    {
        return $this->durgFw->deleteNatOutboundRule($id);
    }

    /**
     * Get NAT 1:1 Rules
     */
    public function getNatOneToOneRules()
    {
        return $this->durgFw->getNatOneToOneRules();
    }

    /**
     * Create NAT 1:1 Rule
     */
    public function createNatOneToOneRule(array $data)
    {
        return $this->durgFw->createNatOneToOneRule($data);
    }

    /**
     * Update NAT 1:1 Rule
     */
    public function updateNatOneToOneRule($id, array $data)
    {
        return $this->durgFw->updateNatOneToOneRule($id, $data);
    }

    /**
     * Delete NAT 1:1 Rule
     */
    public function deleteNatOneToOneRule($id)
    {
        return $this->durgFw->deleteNatOneToOneRule($id);
    }

    /**
     * Get Firewall Aliases
     */
    public function getAliases()
    {
        return $this->durgFw->getFirewallAliases();
    }

    /**
     * Create Firewall Alias
     */
    public function createAlias(array $data)
    {
        return $this->durgFw->createFirewallAlias($data);
    }

    /**
     * Update Firewall Alias
     */
    public function updateAlias(string $id, array $data)
    {
        return $this->durgFw->updateFirewallAlias($id, $data);
    }

    /**
     * Delete Firewall Alias
     */
    public function deleteAlias(string $id)
    {
        return $this->durgFw->deleteFirewallAlias($id);
    }

    /**
     * Get Firewall Schedules
     */
    public function getSchedules()
    {
        return $this->durgFw->getSchedules();
    }

    /**
     * Create Firewall Schedule
     */
    public function createSchedule(array $data)
    {
        return $this->durgFw->createSchedule($data);
    }

    /**
     * Update Firewall Schedule
     */
    public function updateSchedule(int|string $id, array $data)
    {
        return $this->durgFw->updateSchedule($id, $data);
    }

    /**
     * Delete Firewall Schedule
     */
    public function deleteSchedule(int|string $id)
    {
        return $this->durgFw->deleteSchedule($id);
    }

    /**
     * Get Traffic Shaper Limiters
     */
    public function getLimiters()
    {
        return $this->durgFw->getLimiters();
    }

    /**
     * Create Traffic Shaper Limiter
     */
    public function createLimiter(array $data)
    {
        return $this->durgFw->createLimiter($data);
    }

    /**
     * Update Traffic Shaper Limiter
     */
    public function updateLimiter(int|string $id, array $data)
    {
        return $this->durgFw->updateLimiter((string) $id, $data);
    }

    /**
     * Delete Traffic Shaper Limiter
     */
    public function deleteLimiter(int|string $id)
    {
        return $this->durgFw->deleteLimiter((string) $id);
    }

    /**
     * Get Virtual IPs
     */
    public function getVirtualIps()
    {
        return $this->get('/firewall/virtual_ips');
    }

    /**
     * Get IPsec Status (SAs)
     */
    public function getIpsecStatus()
    {
        return $this->durgFw->getIpsecStatus();
    }

    /**
     * Get IPsec SADs (Security Association Database)
     */
    public function getIpsecSads()
    {
        return $this->durgFw->getIpsecSads();
    }

    /**
     * Get IPsec SPDs (Security Policy Database)
     */
    public function getIpsecSpds()
    {
        return $this->durgFw->getIpsecSpds();
    }

    /**
     * Get IPsec Mobile Client Leases and Pools
     */
    public function getIpsecLeases()
    {
        return $this->durgFw->getIpsecLeases();
    }

    /**
     * Disconnect IPsec Phase 1
     */
    public function disconnectIpsecP1($conid = null, $uniqueid = null)
    {
        return $this->durgFw->disconnectIpsecP1($conid, $uniqueid);
    }

    /**
     * Disconnect IPsec Phase 2
     */
    public function disconnectIpsecP2($name = null, $uniqueid = null)
    {
        return $this->durgFw->disconnectIpsecP2($name, $uniqueid);
    }

    /**
     * Connect IPsec Phase 1
     */
    public function connectIpsecP1($conid)
    {
        return $this->durgFw->connectIpsecP1($conid);
    }

    /**
     * Connect IPsec Phase 2
     */
    public function connectIpsecP2($name)
    {
        return $this->durgFw->connectIpsecP2($name);
    }

    /**
     * Delete IPsec SAD entry
     */
    public function deleteIpsecSad($src, $dst, $proto, $spi)
    {
        if (!filter_var($src, FILTER_VALIDATE_IP) || !filter_var($dst, FILTER_VALIDATE_IP)
            || !in_array(strtolower($proto), ['esp', 'ah', 'ipcomp'], true)
            || !preg_match('/\A(?:0x)?[a-f0-9]{1,8}\z/i', $spi)) {
            throw new \InvalidArgumentException('Invalid IPsec security association.');
        }

        return $this->durgFw->deleteIpsecSad($src, $dst, $proto, $spi);
    }

    /**
     * Get OpenVPN Server Status
     */
    public function getOpenVpnServerStatus()
    {
        return $this->durgFw->getOpenVpnServerStatus();
    }

    /**
     * Get DHCP Leases
     */
    public function getDhcpLeases()
    {
        return $this->get('/status/dhcp_server/leases');
    }



    /**
     * Get Services Status
     */
    public function getServicesStatus()
    {
        return $this->get('/status/services');
    }


    /**
     * Create Virtual IP
     */
    public function createVirtualIp(array $data)
    {
        return $this->post('/firewall/virtual_ip', $data);
    }

    /**
     * Update Virtual IP
     */
    public function updateVirtualIp($id, array $data)
    {
        return $this->durgFw->updateVirtualIp((string) $id, $data);
    }

    /**
     * Delete Virtual IP
     */
    public function deleteVirtualIp($id)
    {
        return $this->durgFw->deleteVirtualIp((string) $id);
    }
    /**
     * Get VLANs
     */
    public function getVlans()
    {
        return $this->get('/interface/vlans');
    }

    /**
     * Create VLAN
     */
    public function createVlan(array $data)
    {
        return $this->post('/interface/vlan', $data);
    }

    /**
     * Update VLAN
     */
    public function updateVlan(int $id, array $data)
    {
        return $this->patch("/interface/vlan?id={$id}", $data);
    }

    /**
     * Delete VLAN
     */
    public function deleteVlan(int $id)
    {
        return $this->delete("/interface/vlan", ['id' => $id]);
    }

    /**
     * Get OpenVPN Servers
     */
    public function getOpenVpnServers()
    {
        return $this->durgFw->getOpenVpnServers();
    }

    /**
     * Get OpenVPN Clients
     */
    public function getOpenVpnClients()
    {
        return $this->durgFw->getOpenVpnClients();
    }

    /**
     * Create OpenVPN Server
     */
    public function createOpenVpnServer(array $data)
    {
        return $this->post('/vpn/openvpn/server', $data);
    }

    /**
     * Create OpenVPN Client
     */
    public function createOpenVpnClient(array $data)
    {
        return $this->post('/vpn/openvpn/client', $data);
    }

    /**
     * Delete OpenVPN Server
     */
    public function deleteOpenVpnServer($id)
    {
        return $this->durgFw->deleteOpenVpnInstance((string) $id);
    }

    /**
     * Delete OpenVPN Client
     */
    public function deleteOpenVpnClient($id)
    {
        return $this->durgFw->deleteOpenVpnInstance((string) $id);
    }

    /**
     * Get CARP Status
     */
    public function getCarpStatus()
    {
        return $this->durgFw->getCarpStatus();
    }

    /**
     * Update CARP Status
     */
    public function updateCarpStatus(array $data)
    {
        // The firewall's carp_status/maintenance toggles persistent maintenance mode, enable/disable switch CARP
        // on and off; send only what differs from the current state, then read the state back (HA142 lab test:
        // this method used to report success without contacting the firewall).
        $cur = $this->durgFw->getCarpStatus()['data'] ?? [];
        if (array_key_exists('enable', $data) && (bool)$data['enable'] !== (bool)($cur['enable'] ?? false)) {
            $this->durgFw->post('/api/diagnostics/interface/carp_status/' . ($data['enable'] ? 'enable' : 'disable'), []);
        }
        if (array_key_exists('maintenance_mode', $data) && (bool)$data['maintenance_mode'] !== (bool)($cur['maintenance_mode'] ?? false)) {
            $this->durgFw->post('/api/diagnostics/interface/carp_status/maintenance', []);
        }
        $after = $this->durgFw->getCarpStatus()['data'] ?? [];
        foreach (['enable', 'maintenance_mode'] as $k) {
            if (array_key_exists($k, $data) && (bool)$data[$k] !== (bool)($after[$k] ?? false)) {
                throw new \RuntimeException("the firewall did not apply {$k}");
            }
        }
        return ['status' => 200, 'message' => 'CARP status updated', 'data' => $after];
    }

    /**
     * Get High Availability Sync Settings
     */
    public function getHighAvailabilitySync(): array
    {
        return $this->durgFw->getHighAvailabilitySync();
    }

    /**
     * Update High Availability Sync Settings
     */
    public function updateHighAvailabilitySync(array $data): array
    {
        return $this->durgFw->updateHighAvailabilitySync($data);
    }

    /**
     * Get Certificate Authorities
     */
    public function getCertificateAuthorities()
    {
        return $this->durgFw->getCertificateAuthorities();
    }

    /**
     * Get Certificates
     */
    public function getCertificates()
    {
        return $this->durgFw->getCertificates();
    }

    /**
     * Build a map of cert refid => [service label, ...] for the generic API.
     * Scans Web GUI, OpenVPN, IPsec, and Users for cert references.
     * DURG-FW exposes in_use natively, so this is the generic API-only.
     *
     * @return array|null  null = scan could not run; empty = ran but no refs found
     */
    public function getCertInUseMap(): ?array
    {
        return null;
    }

    /**
     * Create Certificate Authority (Import)
     */
    public function createCertificateAuthority(array $data)
    {
        return $this->durgFw->createCertificateAuthority($data);
    }

    /**
     * Generate Certificate Authority (Internal)
     * the CMS endpoint scheme endpoint: POST /system/certificate_authority/generate
     */
    public function generateCertificateAuthority(array $data)
    {
        return $this->durgFw->generateCertificateAuthority($data);
    }

    /**
     * Create Certificate (Import)
     */
    public function createCertificate(array $data)
    {
        return $this->durgFw->createCertificate($data);
    }

    /**
     * Get IPsec Phase 1s
     */
    public function getIpsecPhase1s()
    {
        return $this->durgFw->getIpsecPhase1s();
    }

    /**
     * Get IPsec Phase 2s
     */
    public function getIpsecPhase2s()
    {
        return $this->durgFw->getIpsecPhase2s();
    }

    /**
     * Create IPsec Phase 1
     */
    public function createIpsecPhase1(array $data)
    {
        return $this->durgFw->createIpsecPhase1($data);
    }

    /**
     * Delete IPsec Phase 1
     */
    public function deleteIpsecPhase1($id)
    {
        return $this->durgFw->deleteIpsecPhase1((string) $id);
    }

    /**
     * Resolve the generic API internal Phase 1 ID (array index)
     */
    public function resolvePhase1Id($id): int
    {
        try {
            $phase1s = $this->getIpsecPhase1s()['data'] ?? [];
            foreach ($phase1s as $p1) {
                if (isset($p1['id']) && (string) $p1['id'] === (string) $id) {
                    return (int) $p1['id'];
                }
                if (isset($p1['ikeid']) && (string) $p1['ikeid'] === (string) $id) {
                    return (int) $p1['id'];
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }
        return (int) $id;
    }

    /**
     * Create IPsec Phase 2
     */
    public function createIpsecPhase2(array $data)
    {
        return $this->durgFw->createIpsecPhase2($data);
    }

    /**
     * Delete IPsec Phase 2
     */
    public function deleteIpsecPhase2(string|int $id)
    {
        return $this->durgFw->deleteIpsecPhase2((string) $id);
    }

    /**
     * Resolve the generic API internal Phase 2 ID (array index)
     */
    public function resolvePhase2Id($id): int
    {
        try {
            $phase2s = $this->getIpsecPhase2s()['data'] ?? [];
            foreach ($phase2s as $p2) {
                if (isset($p2['id']) && (string) $p2['id'] === (string) $id) {
                    return (int) $p2['id'];
                }
                if (isset($p2['uniqid']) && (string) $p2['uniqid'] === (string) $id) {
                    return (int) $p2['id'];
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }
        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * Get DHCP Relay
     */
    public function getDhcpRelay()
    {
        return $this->get('/services/dhcp_relay');
    }

    /**
     * Update DHCP Relay
     */
    public function updateDhcpRelay(array $data)
    {
        return $this->patch('/services/dhcp_relay', $data);
    }



    /**
     * Generate Certificate (Internal)
     */
    public function generateCertificate(array $data)
    {
        return $this->durgFw->generateCertificate($data);
    }

    /**
     * Delete Certificate Authority
     */
    public function deleteCertificateAuthority(string $id)
    {
        return $this->durgFw->deleteCertificateAuthority($id);
    }

    /**
     * Delete Certificate
     */
    public function deleteCertificate(string $id)
    {
        return $this->durgFw->deleteCertificate($id);
    }

    /**
     * Execute a shell command
     */
    public function commandPrompt(string $command)
    {
        return ['status' => 200, 'data' => ['output' => 'Command prompt is not supported on DURG-FW via API.']];
    }

    /**
     * Get DNS Resolver Configuration
     */
    public function getDnsResolver()
    {
        return $this->durgFw->getDnsResolver();
    }

    /**
     * Update DNS Resolver Configuration
     */
    public function updateDnsResolver(array $data)
    {
        return $this->durgFw->updateDnsResolver($data);
    }

    /**
     * Get DNS Resolver Host Overrides
     */
    public function getDnsResolverHostOverrides()
    {
        return $this->durgFw->getDnsResolverHostOverrides();
    }

    /**
     * Create DNS Resolver Host Override
     */
    public function createDnsResolverHostOverride(array $data)
    {
        return $this->durgFw->createDnsResolverHostOverride($data);
    }

    /**
     * Delete DNS Resolver Host Override
     */
    public function deleteDnsResolverHostOverride(string $id)
    {
        return $this->durgFw->deleteDnsResolverHostOverride($id);
    }

    /**
     * Get DHCP Server Configuration
     */
    public function getDhcpServer(string $interface)
    {
        return $this->get('/services/dhcp_server', ['id' => $interface]);
    }

    /**
     * Update DHCP Server Configuration
     */
    public function updateDhcpServer(array $data)
    {
        return $this->patch('/services/dhcp_server', $data);
    }

    public function getWireGuardGeneral(): array
    {
        return $this->durgFw->getWireGuardGeneral();
    }

    public function setWireGuardGeneral(array $data): array
    {
        return $this->durgFw->setWireGuardGeneral($data);
    }

    public function getWireGuardServiceStatus(): array
    {
        return $this->durgFw->getWireGuardServiceStatus();
    }

    public function getWireGuardServiceShow(): array
    {
        return $this->durgFw->getWireGuardServiceShow();
    }

    public function serviceWireGuardAction(string $action): array
    {
        return $this->durgFw->serviceWireGuardAction($action);
    }

    public function generateWireGuardKeyPair(): array
    {
        return $this->durgFw->generateWireGuardKeyPair();
    }

    public function getWireGuardTunnels()
    {
        return $this->get('/vpn/wireguard/tunnels');
    }

    public function getWireGuardTunnel(string $id): array
    {
        return $this->durgFw->getWireGuardTunnel($id);
    }

    public function createWireGuardTunnel(array $data): array
    {
        return $this->durgFw->createWireGuardTunnel($data);
    }

    public function updateWireGuardTunnel(string $id, array $data): array
    {
        return $this->durgFw->updateWireGuardTunnel($id, $data);
    }

    public function deleteWireGuardTunnel(string $id): array
    {
        return $this->durgFw->deleteWireGuardTunnel($id);
    }

    public function toggleWireGuardTunnel(string $id): array
    {
        return $this->durgFw->toggleWireGuardTunnel($id);
    }

    public function getWireGuardPeers()
    {
        return $this->get('/vpn/wireguard/peers');
    }

    public function getWireGuardPeer(string $id): array
    {
        return $this->durgFw->getWireGuardPeer($id);
    }

    public function createWireGuardPeer(array $data): array
    {
        return $this->durgFw->createWireGuardPeer($data);
    }

    public function updateWireGuardPeer(string $id, array $data): array
    {
        return $this->durgFw->updateWireGuardPeer($id, $data);
    }

    public function deleteWireGuardPeer(string $id): array
    {
        return $this->durgFw->deleteWireGuardPeer($id);
    }

    public function toggleWireGuardPeer(string $id): array
    {
        return $this->durgFw->toggleWireGuardPeer($id);
    }

    /**
     * Get ARP Table
     */
    public function getArpTable()
    {
        return $this->get('/diagnostics/arp_table');
    }

    /**
     * Get Firewall States
     */
    public function getFirewallStates()
    {
        return $this->get('/firewall/states');
    }

    /**
     * Get System Logs
     *
     * @param string $type system, firewall, dhcp, auth, ipsec, pptp, openvpn, ntp
     */
    public function getSystemLogs(string $type = 'system')
    {
        $raw = $this->durgFw->getSystemLogs($type);
        $raw = array_reverse($raw);
        $mapped = [];
        foreach ($raw as $entry) {
            if (isset($entry['rulenr'])) {
                $time = isset($entry['__timestamp__']) ? date('M d H:i:s', strtotime($entry['__timestamp__'])) : '-';
                $action = strtoupper($entry['action'] ?? 'PASS');
                $dir = $entry['dir'] ?? '';
                $if = $entry['interface'] ?? '';
                $proto = strtoupper($entry['protoname'] ?? ($entry['protonum'] ?? 'IP'));
                $src = ($entry['src'] ?? '') . (isset($entry['srcport']) && $entry['srcport'] !== '' ? ":{$entry['srcport']}" : '');
                $dst = ($entry['dst'] ?? '') . (isset($entry['dstport']) && $entry['dstport'] !== '' ? ":{$entry['dstport']}" : '');
                $label = !empty($entry['label']) ? " ({$entry['label']})" : '';

                $mapped[] = [
                    'time' => $time,
                    'process' => "filterlog [{$action}]",
                    'pid' => $if ?: '-',
                    'message' => "{$dir} {$proto} {$src} -> {$dst}{$label}",
                ];
            } elseif (isset($entry['line'])) {
                $time = isset($entry['timestamp']) ? date('M d H:i:s', strtotime($entry['timestamp'])) : '-';
                $mapped[] = [
                    'time' => $time,
                    'process' => $entry['process_name'] ?? 'system',
                    'pid' => $entry['pid'] ?? '-',
                    'message' => trim($entry['line']),
                ];
            } else {
                $mapped[] = [
                    'time' => '-',
                    'process' => '-',
                    'pid' => '-',
                    'message' => is_string($entry) ? $entry : json_encode($entry),
                ];
            }
        }
        return ['status' => 200, 'data' => $mapped];
    }

    /**
     * Diagnostics: Command Prompt
     */
    public function diagnosticsCommandPrompt(string $command)
    {
        return ['status' => 200, 'data' => ['output' => 'Command prompt is not supported on DURG-FW via API.']];
    }

    /**
     * Diagnostics: Reboot
     */
    public function diagnosticsReboot()
    {
        return $this->post('/diagnostics/reboot');
    }

    /**
     * Diagnostics: Halt System
     */
    public function diagnosticsHalt()
    {
        return $this->post('/diagnostics/halt_system');
    }

    /**
     * Diagnostics: Get Tables
     */
    public function getDiagnosticsTables()
    {
        return $this->get('/diagnostics/tables');
    }

    /**
     * Diagnostics: SMART Status
     */
    public function getSmartStatus()
    {
        return $this->get('/diagnostics/smart_status');
    }

    /**
     * Diagnostics: Sockets
     */
    public function getSockets()
    {
        return $this->get('/diagnostics/sockets');
    }

    /**
     * Diagnostics: States Summary
     */
    public function getStatesSummary()
    {
        return $this->get('/firewall/states/summary');
    }

    /**
     * Diagnostics: Get Table Content
     */
    public function getDiagnosticsTable(string $table)
    {
        return $this->get('/diagnostics/table', ['id' => $table]);
    }

    /**
     * Get Bind Zones
     */
    public function getBindZones()
    {
        return $this->get('/services/bind/zones');
    }

    /**
     * Get Bind Settings
     */
    public function getBindSettings()
    {
        return $this->get('/services/bind/settings');
    }

    /**
     * Get Certificate Revocation Lists (CRLs)
     */
    public function getCRLs()
    {
        return $this->durgFw->getCRLs();
    }

    /**
     * Get a specific CRL
     */
    public function getCRL($id)
    {
        return $this->durgFw->getCRL((string) $id);
    }

    /**
     * Create/Import CRL
     */
    public function createCRL(array $data)
    {
        return $this->durgFw->createCRL($data);
    }

    /**
     * Delete CRL
     */
    public function deleteCRL($id)
    {
        return $this->durgFw->deleteCRL((string) $id);
    }

    /**
     * Update CRL (Add/Remove Certs)
     */
    public function updateCRL($id, array $data)
    {
        // Assuming PATCH or PUT for update, typically to add revoked certs
        // Using PATCH as it's a modification
        $data['id'] = $id;
        return $this->patch('/system/crl', $data);
    }

    /**
     * Get Bridges
     */
    public function getBridges()
    {
        return $this->get('/interfaces/bridge');
    }

    /**
     * Get specific Bridge
     */
    public function getBridge($id)
    {
        return $this->get('/interfaces/bridge', ['id' => $id]);
    }

    /**
     * Create Bridge
     */
    public function createBridge(array $data)
    {
        return $this->post('/interfaces/bridge', $data);
    }

    /**
     * Update Bridge
     */
    public function updateBridge($id, array $data)
    {
        $data['id'] = $id;
        return $this->patch('/interfaces/bridge', $data);
    }

    /**
     * Delete Bridge
     */
    public function deleteBridge($id)
    {
        return $this->delete('/interfaces/bridge', ['id' => $id]);
    }

    /*
    |--------------------------------------------------------------------------
    | Interfaces: LAGGs
    |--------------------------------------------------------------------------
    */

    public function getLaggs()
    {
        return $this->get('/interfaces/lagg');
    }

    public function getLagg($id)
    {
        return $this->get('/interfaces/lagg', ['id' => $id]);
    }

    public function createLagg(array $data)
    {
        return $this->post('/interfaces/lagg', $data);
    }

    public function updateLagg($id, array $data)
    {
        $data['id'] = $id;
        return $this->patch('/interfaces/lagg', $data);
    }

    public function deleteLagg($id)
    {
        return $this->delete('/interfaces/lagg', ['id' => $id]);
    }

    /*
    |--------------------------------------------------------------------------
    | Interfaces: GRE
    |--------------------------------------------------------------------------
    */

    public function getGres()
    {
        return $this->get('/interfaces/gre');
    }

    public function getGre($id)
    {
        return $this->get('/interfaces/gre', ['id' => $id]);
    }

    public function createGre(array $data)
    {
        return $this->post('/interfaces/gre', $data);
    }

    public function updateGre($id, array $data)
    {
        $data['id'] = $id;
        return $this->patch('/interfaces/gre', $data);
    }

    public function deleteGre($id)
    {
        return $this->delete('/interfaces/gre', ['id' => $id]);
    }

    /*
    |--------------------------------------------------------------------------
    | Interfaces: Wireless
    |--------------------------------------------------------------------------
    */

    public function getWireless()
    {
        return $this->get('/interfaces/wireless');
    }

    public function getWirelessDevice($id)
    {
        return $this->get('/interfaces/wireless', ['id' => $id]);
    }

    public function createWireless(array $data)
    {
        return $this->post('/interfaces/wireless', $data);
    }

    public function updateWireless($id, array $data)
    {
        $data['id'] = $id;
        return $this->patch('/interfaces/wireless', $data);
    }

    public function deleteWireless($id)
    {
        return $this->delete('/interfaces/wireless', ['id' => $id]);
    }

    /*
    |--------------------------------------------------------------------------
    | Interfaces: Loopback
    |--------------------------------------------------------------------------
    */

    public function getLoopbacks()
    {
        return $this->durgFw->getLoopbacks();
    }

    public function getLoopback($id)
    {
        return $this->durgFw->getLoopback($id);
    }

    public function createLoopback(array $data)
    {
        return $this->durgFw->createLoopback($data);
    }

    public function updateLoopback($id, array $data)
    {
        return $this->durgFw->updateLoopback($id, $data);
    }

    public function deleteLoopback($id)
    {
        return $this->durgFw->deleteLoopback($id);
    }

    /*
    |--------------------------------------------------------------------------
    | Interfaces: VXLAN
    |--------------------------------------------------------------------------
    */

    public function getVxlans()
    {
        return $this->durgFw->getVxlans();
    }

    public function getVxlan($id)
    {
        return $this->durgFw->getVxlan($id);
    }

    public function createVxlan(array $data)
    {
        return $this->durgFw->createVxlan($data);
    }

    public function updateVxlan($id, array $data)
    {
        return $this->durgFw->updateVxlan($id, $data);
    }

    public function deleteVxlan($id)
    {
        return $this->durgFw->deleteVxlan($id);
    }

    public function reverseDnsLookup(string $address): array
    {
        return $this->durgFw->reverseDnsLookup($address);
    }

    /*
    |--------------------------------------------------------------------------
    | Diagnostics: Backup/Restore
    |--------------------------------------------------------------------------
    */

    public function backupConfiguration()
    {
        return $this->durgFw->backupConfiguration();
    }

    public function downloadBackup()
    {
        return $this->durgFw->downloadBackup();
    }

    public function restoreConfiguration(array $data)
    {
        return $this->post('/api/v1/diagnostics/restore', $data);
    }

    /*
    |--------------------------------------------------------------------------
    | Diagnostics: Packet Capture
    |--------------------------------------------------------------------------
    */

    public function getPacketCapture()
    {
        return $this->get('/diagnostics/packet_capture');
    }

    public function startPacketCapture(array $data)
    {
        return $this->post('/diagnostics/packet_capture', $data);
    }

    public function stopPacketCapture()
    {
        return $this->post('/diagnostics/packet_capture/stop');
    }

    /*
    |--------------------------------------------------------------------------
    | Diagnostics: Test Port
    |--------------------------------------------------------------------------
    */

    public function testPort(array $data)
    {
        return $this->post('/diagnostics/test_port', $data);
    }

    /*
    |--------------------------------------------------------------------------
    | Services: NTP
    |--------------------------------------------------------------------------
    */
    public function getNtp()
    {
        return $this->get('/api/v1/services/ntp');
    }

    public function updateNtp(array $data)
    {
        return $this->put('/api/v1/services/ntp', $data);
    }

    /*
    |--------------------------------------------------------------------------
    | Services: SNMP
    |--------------------------------------------------------------------------
    */
    public function getSnmp()
    {
        return $this->get('/api/v1/services/snmp');
    }

    public function updateSnmp(array $data)
    {
        return $this->put('/api/v1/services/snmp', $data);
    }

    /*
    |--------------------------------------------------------------------------
    | Services: Captive Portal
    |--------------------------------------------------------------------------
    */
    public function getCaptivePortalZones()
    {
        return $this->durgFw->getCaptivePortalZones();
    }

    public function getCaptivePortalSessions()
    {
        return $this->durgFw->getCaptivePortalSessions();
    }

    public function createCaptivePortalZone(array $data)
    {
        return $this->durgFw->createCaptivePortalZone($data);
    }

    public function deleteCaptivePortalZone(string $uuid)
    {
        return $this->durgFw->deleteCaptivePortalZone($uuid);
    }

    /*
    |--------------------------------------------------------------------------
    | Services: DNS Forwarder (Dnsmasq)
    |--------------------------------------------------------------------------
    */
    public function getDnsForwarderSettings()
    {
        return $this->durgFw->getDnsForwarderSettings();
    }

    public function getDnsForwarderHostOverrides()
    {
        return $this->durgFw->getDnsForwarderHostOverrides();
    }

    public function createDnsForwarderHostOverride(array $data)
    {
        return $this->durgFw->createDnsForwarderHostOverride($data);
    }

    public function deleteDnsForwarderHostOverride(string $uuid)
    {
        return $this->durgFw->deleteDnsForwarderHostOverride($uuid);
    }

    /*
    |--------------------------------------------------------------------------
    | Services: UPnP
    |--------------------------------------------------------------------------
    */
    public function getUpnp()
    {
        return $this->get('/api/v1/services/upnp');
    }

    public function updateUpnp(array $data)
    {
        return $this->put('/api/v1/services/upnp', $data);
    }

    /**
     * Get REST API Version
     */
    public function getApiVersion()
    {
        $info = $this->durgFw->getSystemInformation();
        return [
            'status' => 200,
            'data' => [
                'output' => $info['data']['product_version'] ?? 'DURG-FW',
            ],
        ];
    }

    /**
     * Refreshes the full system status by querying multiple endpoints.
     */
    public function refreshSystemStatus()
    {
        return $this->durgFw->refreshSystemStatus();
    }

    /*
    |--------------------------------------------------------------------------
    | Syslog & Remote Logging Settings
    |--------------------------------------------------------------------------
    */
    public function getSyslogSettings()
    {
        return $this->durgFw->getSyslogSettings();
    }

    public function getSyslogDestinations()
    {
        return $this->durgFw->getSyslogDestinations();
    }

    public function createSyslogDestination(array $data)
    {
        return $this->durgFw->createSyslogDestination($data);
    }

    public function deleteSyslogDestination(string $uuid)
    {
        return $this->durgFw->deleteSyslogDestination($uuid);
    }

    public function getSyslogServiceStatus()
    {
        return $this->durgFw->getSyslogServiceStatus();
    }

    public function getSyslogStats()
    {
        return $this->durgFw->getSyslogStats();
    }

    /*
    |--------------------------------------------------------------------------
    | Diagnostics: Kernel Routing Table
    |--------------------------------------------------------------------------
    */
    public function getKernelRoutes()
    {
        return $this->durgFw->getKernelRoutes();
    }

    /*
    |--------------------------------------------------------------------------
    | Services: Monit System & Service Monitoring
    |--------------------------------------------------------------------------
    */
    public function getMonitStatus()
    {
        return $this->durgFw->getMonitStatus();
    }

    public function getMonitServiceStatus()
    {
        return $this->durgFw->getMonitServiceStatus();
    }

    public function startMonitService()
    {
        return $this->durgFw->startMonitService();
    }

    public function stopMonitService()
    {
        return $this->durgFw->stopMonitService();
    }

    public function restartMonitService()
    {
        return $this->durgFw->restartMonitService();
    }

    public function reconfigureMonitService()
    {
        return $this->durgFw->reconfigureMonitService();
    }

    public function getMonitSettings()
    {
        return $this->durgFw->getMonitSettings();
    }

    public function updateMonitSettings(array $data)
    {
        return $this->durgFw->updateMonitSettings($data);
    }

    public function getMonitServices()
    {
        return $this->durgFw->getMonitServices();
    }

    public function getMonitService(string $uuid)
    {
        return $this->durgFw->getMonitService($uuid);
    }

    public function createMonitService(array $data)
    {
        return $this->durgFw->createMonitService($data);
    }

    public function updateMonitService(string $uuid, array $data)
    {
        return $this->durgFw->updateMonitService($uuid, $data);
    }

    public function deleteMonitService(string $uuid)
    {
        return $this->durgFw->deleteMonitService($uuid);
    }

    public function toggleMonitService(string $uuid)
    {
        return $this->durgFw->toggleMonitService($uuid);
    }

    public function getMonitAlerts()
    {
        return $this->durgFw->getMonitAlerts();
    }

    public function getMonitAlert(string $uuid)
    {
        return $this->durgFw->getMonitAlert($uuid);
    }

    public function createMonitAlert(array $data)
    {
        return $this->durgFw->createMonitAlert($data);
    }

    public function updateMonitAlert(string $uuid, array $data)
    {
        return $this->durgFw->updateMonitAlert($uuid, $data);
    }

    public function deleteMonitAlert(string $uuid)
    {
        return $this->durgFw->deleteMonitAlert($uuid);
    }

    public function toggleMonitAlert(string $uuid)
    {
        return $this->durgFw->toggleMonitAlert($uuid);
    }

    public function getMonitTests()
    {
        return $this->durgFw->getMonitTests();
    }

    public function getMonitTest(string $uuid)
    {
        return $this->durgFw->getMonitTest($uuid);
    }

    /*
    |--------------------------------------------------------------------------
    | Services: Intrusion Detection & Prevention (IDS / IPS / Suricata)
    |--------------------------------------------------------------------------
    */
    public function getIdsStatus()
    {
        return $this->durgFw->getIdsStatus();
    }

    public function getIdsServiceStatus()
    {
        return $this->durgFw->getIdsServiceStatus();
    }

    public function getIdsSettings()
    {
        return $this->durgFw->getIdsSettings();
    }

    public function updateIdsSettings(array $data)
    {
        return $this->durgFw->updateIdsSettings($data);
    }

    public function getIdsAlerts()
    {
        return $this->durgFw->getIdsAlerts();
    }

    public function startIdsService()
    {
        return $this->durgFw->startIdsService();
    }

    public function stopIdsService()
    {
        return $this->durgFw->stopIdsService();
    }

    public function restartIdsService()
    {
        return $this->durgFw->restartIdsService();
    }

    public function reconfigureIdsService()
    {
        return $this->durgFw->reconfigureIdsService();
    }

    public function updateIdsRules()
    {
        return $this->durgFw->updateIdsRules();
    }

    public function getIdsRulesets()
    {
        return $this->durgFw->getIdsRulesets();
    }

    public function toggleIdsRuleset(string $filename)
    {
        return $this->durgFw->toggleIdsRuleset($filename);
    }

    public function getIdsUserRules()
    {
        return $this->durgFw->getIdsUserRules();
    }

    public function getIdsUserRule(string $uuid)
    {
        return $this->durgFw->getIdsUserRule($uuid);
    }

    public function createIdsUserRule(array $data)
    {
        return $this->durgFw->createIdsUserRule($data);
    }

    public function updateIdsUserRule(string $uuid, array $data)
    {
        return $this->durgFw->updateIdsUserRule($uuid, $data);
    }

    public function deleteIdsUserRule(string $uuid)
    {
        return $this->durgFw->deleteIdsUserRule($uuid);
    }

    public function toggleIdsUserRule(string $uuid)
    {
        return $this->durgFw->toggleIdsUserRule($uuid);
    }

    /**
     * Format a byte count into a human-readable string (e.g. "1.23 GiB").
     * Used by getWireGuardServiceShow() to normalise wg show dump output.
     */
    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) return '0 B';
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $i = (int) floor(log($bytes, 1024));
        $i = min($i, count($units) - 1);
        return round($bytes / (1024 ** $i), 2) . ' ' . $units[$i];
    }
}

