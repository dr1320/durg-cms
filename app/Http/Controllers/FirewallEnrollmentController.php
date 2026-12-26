<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\DurgEnrollmentService;
use Illuminate\Http\Request;

/**
 * DURG-CMS 2.7.0: add or renew a DURG-FW by uploading its enrollment file (System > DURG-CMS on the unit).
 * The API key and secret go from the encrypted file straight into the database; nobody types or sees them.
 */
class FirewallEnrollmentController extends Controller
{
    private function companies()
    {
        $user = auth()->user();
        if (!$user || $user->isReadOnly() || (!$user->isGlobalAdmin() && !$user->isCompanyAdmin())) {
            abort(403);
        }
        return $user->isGlobalAdmin() ? Company::orderBy('name')->get() : collect([$user->company]);
    }

    public function create(DurgEnrollmentService $svc)
    {
        return view('firewalls.enroll', ['companies' => $this->companies(), 'keypair' => $svc->keypairAvailable()]);
    }

    public function store(Request $request, DurgEnrollmentService $svc)
    {
        $companies = $this->companies();
        $v = $request->validate([
            'enrollment_file' => 'required|file|max:64',
            'company_id' => 'nullable|integer',
            'name' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'moved' => 'nullable|boolean',
        ]);
        $company = isset($v['company_id']) ? $companies->firstWhere('id', (int) $v['company_id']) : null;
        if (isset($v['company_id']) && !$company) {
            abort(403, 'You can only add firewalls for your own group.');
        }
        $company ??= $companies->count() === 1 ? $companies->first() : null;
        try {
            $rec = $svc->read((string) file_get_contents($request->file('enrollment_file')->getRealPath()));
            // a renewal must stay within the companies this user may manage
            $existing = \App\Models\Firewall::where('durg_site_id', $rec['site_id'])->first()
                ?? \App\Models\Firewall::whereNull('durg_site_id')->where('url', $rec['mgmt_url'])->first();
            if ($existing && !$companies->contains('id', $existing->company_id)) {
                abort(403, 'This site belongs to another group.');
            }
            [$fw, $what] = $svc->apply($rec, $company, $v['name'] ?? null, $v['address'] ?? null, false, true, (bool) ($v['moved'] ?? false));
        } catch (\RuntimeException $e) {
            return back()->withInput($request->only('company_id', 'name', 'address', 'moved'))
                ->withErrors(['enrollment_file' => $e->getMessage()]);
        } finally {
            unset($rec);
        }
        $msg = match ($what) {
            'created' => "DURG-FW {$fw->name} added (site {$fw->durg_site_id}, {$fw->durg_tier} tier). Delete the enrollment file now.",
            'renewed' => "DURG-FW {$fw->name}: new API key installed (site {$fw->durg_site_id}, {$fw->durg_tier} tier). Delete the enrollment file now.",
            default => "This enrollment file was already imported for {$fw->name}: nothing changed.",
        };
        return redirect()->route('firewall.dashboard', $fw)->with('success', $msg);
    }
}
