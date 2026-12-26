<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $r['title'] }}</title>
<style>
    @page { margin: 14mm 12mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #1c2430; }
    h1 { font-size: 15pt; margin: 0 0 2mm; }
    h2 { font-size: 10.5pt; margin: 6mm 0 2mm; border-bottom: 0.4pt solid #9aa6b4; padding-bottom: 1mm; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 2mm; }
    th { text-align: left; background: #eef2f6; font-weight: bold; padding: 1.4mm; border: 0.3pt solid #c9d2dc; }
    td { padding: 1.4mm; border: 0.3pt solid #c9d2dc; vertical-align: top; word-wrap: break-word; }
    .note { color: #5a6878; font-size: 7.5pt; }
    .sev { font-weight: bold; padding: 0.4mm 1.6mm; }
    .sev-critical { background: #c62828; color: #fff; } .sev-high { background: #f0a050; } .sev-warning { background: #f7dc6f; }
    .meta { color: #5a6878; margin-bottom: 3mm; }
</style></head>
<body>
    <h1>{{ $r['title'] }}</h1>
    <div class="meta">DURG-CMS · {{ $r['period_label'] }} · {{ __('generated') }} {{ now()->toDateTimeString() }} {{ __('by') }} {{ $r['generated_by'] }}</div>
    @include('reports._body', ['r' => $r, 'c' => ['h2' => '', 'table' => '', 'th' => '', 'td' => '', 'note' => 'note',
        'sev_critical' => 'sev sev-critical', 'sev_high' => 'sev sev-high', 'sev_warning' => 'sev sev-warning']])
</body></html>
