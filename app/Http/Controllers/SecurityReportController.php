<?php

namespace App\Http\Controllers;

use App\Models\Firewall;
use App\Services\DurgReportBuilder;
use App\Support\DurgAudit;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;

/**
 * DURG-CMS 3.0.0: security reports - all units (global admins: optionally one company; everybody else:
 * their company) or one firewall; 1, 7 or 30 days; on screen, as PDF or as CSV.
 */
class SecurityReportController extends Controller
{
    public function fleet(Request $request, DurgReportBuilder $builder)
    {
        $user = $request->user();
        $cid = $user->isGlobalAdmin() ? ($request->integer('company') ?: null) : null;
        return $this->respond($request, $builder->build($user, $request->integer('days', 7), null, $cid));
    }

    public function firewall(Request $request, Firewall $firewall, DurgReportBuilder $builder)
    {
        return $this->respond($request, $builder->build($request->user(), $request->integer('days', 7), $firewall));
    }

    /** DURG-CMS 3.2.0-rc10: download a unit-made report (JSON as fingerprinted on the unit) */
    public function unitReport(Request $request, Firewall $firewall, \App\Models\FirewallUnitReport $unitReport)
    {
        abort_unless($unitReport->firewall_id === $firewall->id, 404);
        abort_unless(hash_equals($unitReport->sha256, hash('sha256', $unitReport->report)), 409, 'stored report does not match its fingerprint');
        DurgAudit::log('report.download', ['format' => 'unit-json', 'firewall' => $firewall->id, 'report' => $unitReport->report_id, 'sha256' => $unitReport->sha256]);
        return response($unitReport->report, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="durg-fw-security-report-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $firewall->name)
                . '-' . $unitReport->report_id . '.json"',
            'X-Report-SHA256' => $unitReport->sha256,
        ]);
    }

    private function respond(Request $request, array $r)
    {
        $format = $request->query('format', 'html');
        $base = 'durg-security-report-' . ($r['firewall']?->name ? preg_replace('/[^A-Za-z0-9._-]/', '_', $r['firewall']->name) . '-' : '')
            . $r['days'] . 'd-' . now()->format('Ymd-Hi');
        if ($format === 'csv') {
            DurgAudit::log('report.download', ['format' => 'csv', 'scope' => $r['scope'], 'days' => $r['days']]);
            return response(DurgReportBuilder::csv($r), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $base . '.csv"',
            ]);
        }
        if ($format === 'pdf') {
            DurgAudit::log('report.download', ['format' => 'pdf', 'scope' => $r['scope'], 'days' => $r['days']]);
            $opt = new Options();
            $opt->set('isRemoteEnabled', false);          // nothing is fetched while rendering
            $opt->set('isPhpEnabled', false);
            $opt->set('defaultFont', 'DejaVu Sans');
            $pdf = new Dompdf($opt);
            $pdf->loadHtml(view('reports.pdf', ['r' => $r])->render(), 'UTF-8');
            $pdf->setPaper('A4', 'landscape');
            $pdf->render();
            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $base . '.pdf"',
            ]);
        }
        $companies = $request->user()->isGlobalAdmin()
            ? \App\Models\Company::whereIn('id', Firewall::select('company_id'))->orderBy('name')->pluck('name', 'id')->all() : [];
        $unitReports = $r['firewall'] ? \App\Models\FirewallUnitReport::where('firewall_id', $r['firewall']->id)
            ->orderByDesc('generated_at')->limit(30)->get(['id', 'report_id', 'source', 'made_by', 'generated_at', 'period_from', 'period_to', 'sha256']) : collect();
        $unitStatus = $r['firewall'] ? \Illuminate\Support\Facades\Cache::get('unit_reports_status_' . $r['firewall']->id) : null;
        return view('reports.index', ['r' => $r, 'companies' => $companies, 'companyId' => $request->integer('company') ?: null,
            'unitReports' => $unitReports, 'unitStatus' => $unitStatus]);
    }
}
