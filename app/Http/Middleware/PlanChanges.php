<?php

namespace App\Http\Middleware;

use App\Models\Firewall;
use App\Services\ChangePlanner;
use App\Services\PlanRecorder;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * DURG-CMS 3.3: changes to aliases, rules and NAT become a plan instead of going to the firewall at once.
 */
class PlanChanges
{
    private const PAGES = ['firewall/*/firewall/aliases*', 'firewall/*/firewall/rules*', 'firewall/*/firewall/nat*',
        'firewalls/bulk/store/alias', 'firewalls/bulk/store/nat', 'firewalls/bulk/store/rule'];

    public function __construct(private PlanRecorder $recorder, private ChangePlanner $planner) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || ! $request->is(self::PAGES)) {
            return $next($request);
        }
        $this->recorder->start();
        try {
            $response = $next($request);
        } finally {
            $ops = $this->recorder->stop();
        }
        foreach ($this->recorder->dirtyBefore() as $id => $was) {
            Firewall::whereKey($id)->update(['is_dirty' => $was]);      // nothing has been changed on the unit yet
        }
        $user = $request->user();
        $failed = $response->getStatusCode() >= 400 || ($response instanceof RedirectResponse && $request->hasSession()
            && array_intersect(['error', 'errors'], (array) $request->session()->get('_flash.new', [])));   // not what the page before left;
        if (! $ops || ! $user || $failed) {
            return $response;
        }
        $plan = $this->planner->create($this->title($request, $ops), $ops, $user);
        $url = route('changes.show', $plan);
        if ($response instanceof JsonResponse) {
            return new JsonResponse(['success' => true, 'redirect' => $url, 'plan' => $plan->id]);
        }
        $request->session()->forget('success');
        // the bulk page reports every firewall as pushed; only those left out of the plan matter now
        $left = array_values(array_filter((array) $request->session()->get('bulk_results'), fn ($l) => ! str_ends_with((string) $l, 'Configuration pushed.')));
        $request->session()->flash('bulk_results', $left);

        return redirect($url);
    }

    private function title(Request $request, array $ops): string
    {
        $words = ['add' => 'Add', 'set' => 'Change', 'del' => 'Delete', 'toggle' => 'Switch'];
        $kinds = ['alias' => 'alias', 'filter' => 'firewall rule', 'd_nat' => 'port forward', 'source_nat' => 'outbound NAT rule', 'one_to_one' => '1:1 NAT rule', 'snat_mode' => 'outbound NAT mode'];
        $all = array_merge(...array_values($ops));
        $o = $all[0];
        $name = $o['fields']['name'] ?? $o['fields']['description'] ?? $o['fields']['descr'] ?? '';
        $n = count(array_unique(array_map(fn ($x) => $x['kind'].$x['uuid'], $ops[array_key_first($ops)])));

        return $words[$o['op']].' '.$kinds[$o['kind']].($name !== '' ? ' "'.$name.'"' : '').($n > 1 ? ' and '.($n - 1).' more' : '');
    }
}
