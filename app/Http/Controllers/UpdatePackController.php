<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use App\Models\FirewallSummary;
use App\Models\SystemSetting;
use App\Models\UpdatePack;
use App\Models\UpdatePackPush;
use App\Services\UpdatePusher;
use App\Support\DurgAudit;
use Illuminate\Http\Request;

/**
 * DURG-CMS 3.2: the fleet update channel. Packs are imported on the DURG-CMS host (durgctl sigpack-import,
 * durgctl fwpack-import); a global administrator pushes one to all units, a company's units or chosen units.
 *   /updates/signatures   IDS rules and antivirus databases
 *   /updates/firmware     offline firmware updates (staged on the unit, installed on reboot)
 */
class UpdatePackController extends Controller
{
    private function kind(string $kind): string
    {
        abort_unless(isset(UpdatePack::KINDS[$kind]), 404);
        return $kind;
    }

    public function index(string $kind)
    {
        $kind = $this->kind($kind);
        $packs = UpdatePack::where('kind', $kind)->orderByDesc('id')->get();
        $units = Firewall::with('company')->orderBy('name')->get();
        $last = UpdatePackPush::with('pack')->whereIn('id', UpdatePackPush::selectRaw('max(update_pack_pushes.id)')
            ->join('update_packs', 'update_packs.id', '=', 'update_pack_pushes.update_pack_id')
            ->where('update_packs.kind', $kind)->groupBy('update_pack_pushes.firewall_id'))->get()->keyBy('firewall_id');
        $sums = FirewallSummary::whereIn('firewall_id', $units->pluck('id'))->get()->keyBy('firewall_id');

        $rows = $units->map(function (Firewall $fw) use ($last, $sums) {
            $d = $sums[$fw->id]?->data ?? [];
            $p = $last[$fw->id] ?? null;
            return [
                'id' => $fw->id, 'name' => $fw->name, 'company' => $fw->company?->name,
                'monitor' => $fw->isMonitorTier(),
                'version' => $d['product_version'] ?? null,
                'ids_age' => $d['ids']['rules_age_days'] ?? null,
                'av_age' => $d['av']['db_age_days'] ?? null,
                'push' => $p ? ['pack' => $p->pack?->name, 'state' => $p->state, 'message' => $p->message,
                    'progress' => $p->pack && $p->pack->size ? (int) floor(100 * $p->sent / $p->pack->size) : 0,
                    'when' => ($p->finished_at ?? $p->updated_at)?->diffForHumans()] : null,
            ];
        });

        return view('update-packs.index', ['kind' => $kind, 'label' => UpdatePack::KINDS[$kind]['label'], 'packs' => $packs,
            'units' => $rows, 'companies' => $units->pluck('company')->filter()->unique('id')->values(),
            'baseline' => SystemSetting::where('key', 'durg_baseline_release')->value('value')]);
    }

    public function push(Request $request, string $kind, UpdatePack $pack)
    {
        $kind = $this->kind($kind);
        abort_unless($pack->kind === $kind, 404);
        $v = $request->validate([
            'scope' => ['required', 'in:all,company,units'],
            'company_id' => ['required_if:scope,company', 'nullable', 'integer'],
            'units' => ['required_if:scope,units', 'array'],
            'units.*' => ['integer'],
            'reboot' => ['nullable', 'boolean'],
            'force' => ['nullable', 'boolean'],
        ]);
        if (!is_readable($pack->path())) {
            return back()->withErrors(['pack' => __('The pack file is missing on DURG-CMS; import it again.')]);
        }
        $q = Firewall::query();
        if ($v['scope'] === 'company') {
            $q->where('company_id', $v['company_id']);
        } elseif ($v['scope'] === 'units') {
            $q->whereIn('id', $v['units'] ?? []);
        }
        $units = $q->get();
        // 3.3: firmware needs a second person and rings; only lab units are updated directly
        if ($kind === 'firmware' && $units->contains(fn ($fw) => !$fw->is_lab && !$fw->isMonitorTier())) {
            return back()->withErrors(['pack' => __('Firmware is pushed directly only to lab units. Make an update campaign for the others.')]);
        }
        ['queued' => $queued, 'skipped' => $skipped, 'paired' => $paired] = app(UpdatePusher::class)
            ->push($pack, $units, $request->user()->id, !empty($v['reboot']), !empty($v['force']));
        DurgAudit::log('updatepack.push', ['kind' => $kind, 'pack' => $pack->id, 'name' => $pack->name, 'scope' => $v['scope'],
            'queued' => $queued, 'skipped' => count($skipped), 'reboot' => !empty($v['reboot']), 'force' => !empty($v['force']), 'ha_pairs_ordered' => $paired]);

        return redirect()->route('updates.index', $kind)->with('success',
            trans_choice(':n unit is being updated.|:n units are being updated.', $queued, ['n' => $queued])
            . ($paired ? ' ' . trans_choice(':n HA pair is updated in order (secondary first).|:n HA pairs are updated in order (secondary first).', $paired, ['n' => $paired]) : '')
            . ($skipped ? ' ' . __('Skipped') . ': ' . implode(', ', array_slice($skipped, 0, 10)) . (count($skipped) > 10 ? ' …' : '') : ''));
    }

    public function destroy(string $kind, UpdatePack $pack)
    {
        $kind = $this->kind($kind);
        abort_unless($pack->kind === $kind, 404);
        if ($pack->pushes()->active()->exists()) {
            return back()->withErrors(['pack' => __('The pack is being pushed; delete it when the updates are done.')]);
        }
        if (\App\Models\UpdateCampaign::where('update_pack_id', $pack->id)->whereIn('status', ['open', 'stopped'])->exists()) {
            return back()->withErrors(['pack' => __('An update campaign uses this pack; cancel the campaign first.')]);
        }
        @unlink($pack->path());
        DurgAudit::log('updatepack.delete', ['kind' => $kind, 'pack' => $pack->id, 'name' => $pack->name, 'sha256' => $pack->sha256]);
        $pack->delete();
        return redirect()->route('updates.index', $kind)->with('success', __('Pack deleted.'));
    }
}
