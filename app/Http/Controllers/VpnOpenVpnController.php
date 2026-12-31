<?php

namespace App\Http\Controllers;

use App\Support\OpenVpnServerForm;
use Illuminate\Http\Request;

class VpnOpenVpnController extends Controller
{
    public function servers(\App\Models\Firewall $firewall)
    {
        $api = new \App\Services\FirewallApiService($firewall);
        $servers = [];
        try {
            $servers = $api->getOpenVpnServers()['data'] ?? [];
        } catch (\Exception $e) {
            // Log error or handle it
        }
        return view('vpn.openvpn.servers', compact('firewall', 'servers'));
    }

    public function clients(\App\Models\Firewall $firewall)
    {
        $api = new \App\Services\FirewallApiService($firewall);
        $clients = [];
        try {
            $clients = $api->getOpenVpnClients()['data'] ?? [];
        } catch (\Exception $e) {
            // Log error or handle it
        }
        return view('vpn.openvpn.clients', compact('firewall', 'clients'));
    }

    public function createServer(\App\Models\Firewall $firewall)
    {
        return $this->form($firewall);
    }

    public function storeServer(Request $request, \App\Models\Firewall $firewall)
    {
        return $this->save($firewall, 'created', fn ($api) => $api->createOpenVpnServer($request->except(['_token'])));
    }

    public function editServer(\App\Models\Firewall $firewall, $id)
    {
        return $this->form($firewall, (string) $id);
    }

    public function updateServer(Request $request, \App\Models\Firewall $firewall, $id)
    {
        return $this->save($firewall, 'updated', fn ($api) => $api->updateOpenVpnServer((string) $id, $request->except(['_token', '_method'])));
    }

    /** the form shows the unit's own values and choices, never defaults of DURG-CMS */
    private function form(\App\Models\Firewall $firewall, ?string $id = null)
    {
        try {
            $instance = $firewall->durgFwApi()->getOpenVpnServer($id)['data'];
        } catch (\Exception $e) {
            return redirect()->route('vpn.openvpn.servers', $firewall)
                ->with('error', 'Failed to load the OpenVPN server: '.$e->getMessage());
        }

        return view('vpn.openvpn.edit-server', ['firewall' => $firewall, 'id' => $id, 'fields' => OpenVpnServerForm::fields($instance)]);
    }

    private function save(\App\Models\Firewall $firewall, string $done, callable $call)
    {
        try {
            $res = $call($firewall->durgFwApi());
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'OpenVPN server not '.$done.': '.$e->getMessage());
        }
        $to = redirect()->route('vpn.openvpn.servers', $firewall);
        if (! $res['changed']) {
            return $to->with('success', 'Nothing was changed; the OpenVPN server was not restarted.');
        }
        if ($res['applied'] !== null) {
            return $to->with('error', "OpenVPN server {$done}, but it was not restarted and may still use its old settings: {$res['applied']}");
        }

        return $to->with('success', "OpenVPN server {$done} successfully.");
    }

    public function destroyServer(\App\Models\Firewall $firewall, $id)
    {
        try {
            $api = new \App\Services\FirewallApiService($firewall);
            $api->deleteOpenVpnServer($id);
            return back()->with('success', 'OpenVPN server deleted successfully.');
        } catch (\Exception $e) {
            return back()->with('error', 'Failed to delete OpenVPN server: ' . $e->getMessage());
        }
    }
}
