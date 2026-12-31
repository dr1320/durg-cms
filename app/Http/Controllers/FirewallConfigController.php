<?php

namespace App\Http\Controllers;

use App\Jobs\PullFirewallConfigBackupJob;
use App\Models\ConfigBaseline;
use App\Models\ConfigSnapshot;
use App\Models\Firewall;
use App\Services\ConfigDriftDetector;
use App\Services\ConfigSnapshotStore;
use App\Support\DurgAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** DURG-CMS 3.3: configuration history of one unit, its approved baseline and the differences (global administrators) */
class FirewallConfigController extends Controller
{
    public function __construct(private ConfigSnapshotStore $store, private ConfigDriftDetector $detector) {}

    public function index(Firewall $firewall)
    {
        $this->store->importLegacy($firewall);
        $snapshots = ConfigSnapshot::where('firewall_id', $firewall->id)->orderByDesc('id')->get();
        $baseline = $this->store->baseline($firewall);
        $changes = $error = null;
        if ($baseline?->snapshot && $snapshots->isNotEmpty()) {
            [$changes, $error] = $this->diff($baseline->snapshot, $snapshots->first());
        }

        return view('firewall.configuration.index', compact('firewall', 'snapshots', 'baseline', 'changes', 'error') + [
            'backup' => $firewall->configBackup,
            'history' => ConfigBaseline::with(['approvedBy', 'snapshot'])->where('firewall_id', $firewall->id)->orderByDesc('id')->limit(10)->get()]);
    }

    public function compare(Firewall $firewall, int $from, int $to)
    {
        $a = $this->find($firewall, $from);
        $b = $this->find($firewall, $to);
        [$changes, $error] = $this->diff($a, $b);

        return view('firewall.configuration.compare', compact('firewall', 'a', 'b', 'changes', 'error'));
    }

    public function check(Firewall $firewall)
    {
        PullFirewallConfigBackupJob::dispatch($firewall->id, 'manual');

        return back()->with('success', 'The configuration is being read. Reload this page in a moment.');
    }

    public function approve(Request $request, Firewall $firewall, int $snapshot)
    {
        $v = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $snap = $this->find($firewall, $snapshot);
        $this->store->read($snap);      // a damaged file cannot become the baseline
        ConfigBaseline::create(['firewall_id' => $firewall->id, 'config_snapshot_id' => $snap->id, 'approved_by' => $request->user()->id, 'note' => $v['note']]);
        DurgAudit::log('config-baseline-approved', ['firewall' => $firewall->id, 'snapshot' => $snap->id, 'sha256' => $snap->sha256_hash]);
        $this->detector->check($firewall);

        return redirect()->route('firewall.configuration.index', $firewall)->with('success', 'Approved as the baseline of this firewall.');
    }

    /** the complete file with all secrets: audited */
    public function download(Firewall $firewall, int|ConfigSnapshot $snapshot)
    {
        $snap = $snapshot instanceof ConfigSnapshot ? $snapshot : $this->find($firewall, $snapshot);
        try {
            $xml = $this->store->read($snap);
        } catch (\Throwable $e) {
            Log::error("Firewall [{$firewall->id}] configuration {$snap->id} not readable: ".$e->getMessage());

            return back()->with('error', 'This configuration cannot be read (damaged, or stored with another APP_KEY).');
        }
        DurgAudit::log('config-download', ['firewall' => $firewall->id, 'snapshot' => $snap->id]);

        return response($xml, 200, ['Content-Type' => 'application/xml', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug($firewall->name) ?: 'firewall').'_config_'.$snap->taken_at->format('Ymd_His').'.xml"']);
    }

    /** a snapshot of another firewall is "not found" */
    private function find(Firewall $firewall, int $id): ConfigSnapshot
    {
        return ConfigSnapshot::where('firewall_id', $firewall->id)->findOrFail($id);
    }

    /** @return array{0: ?array, 1: ?string} */
    private function diff(ConfigSnapshot $a, ConfigSnapshot $b): array
    {
        try {
            return [$this->detector->changes($a, $b), null];
        } catch (\Throwable $e) {
            Log::error("configurations {$a->id} and {$b->id} not comparable: ".$e->getMessage());

            return [null, 'These configurations cannot be compared (damaged, or stored with another APP_KEY).'];
        }
    }
}
