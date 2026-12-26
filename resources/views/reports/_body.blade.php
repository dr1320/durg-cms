{{-- DURG-CMS 3.0.0: report content, shared by the screen and the PDF (plain tables, classes from the caller: $c) --}}
@php
    $sevc = fn ($s) => $c['sev_' . $s] ?? '';
    $fmt = fn ($n) => number_format((int) $n);
    $pct = fn ($p) => $p[1] > 0 ? $p[0] . ' / ' . $p[1] . ' (' . round($p[0] * 100 / $p[1]) . ' %)' : '-';
@endphp
<h2 class="{{ $c['h2'] }}">{{ __('Summary') }}</h2>
<table class="{{ $c['table'] }}">
    <tr><th class="{{ $c['th'] }}">{{ __('Period') }}</th><td class="{{ $c['td'] }}">{{ $r['period_label'] }}: {{ $r['start']->toDateTimeString() }} – {{ $r['end']->toDateTimeString() }}</td>
        <th class="{{ $c['th'] }}">{{ __('Units') }}</th><td class="{{ $c['td'] }}">{{ $r['unit_count'] }}</td></tr>
    <tr><th class="{{ $c['th'] }}">{{ __('Alerts (critical / high / warning)') }}</th><td class="{{ $c['td'] }}">{{ $r['counts']['critical'] }} / {{ $r['counts']['high'] }} / {{ $r['counts']['warning'] }}</td>
        <th class="{{ $c['th'] }}">{{ __('Still open / resolved / acknowledged') }}</th><td class="{{ $c['td'] }}">{{ $r['counts']['open'] }} / {{ $r['counts']['resolved'] }} / {{ $r['counts']['acknowledged'] }}</td></tr>
    <tr><th class="{{ $c['th'] }}">{{ __('IDS alerts (high) · dropped by IPS') }}</th><td class="{{ $c['td'] }}">{{ $fmt($r['threats']['ids_total']) }} ({{ $fmt($r['threats']['ids_high']) }}) · {{ $fmt($r['threats']['ids_blocked']) }}</td>
        <th class="{{ $c['th'] }}">{{ __('Applications detected · blocked') }}</th><td class="{{ $c['td'] }}">{{ $fmt($r['threats']['apps_total']) }} · {{ $fmt($r['threats']['apps_blocked']) }}</td></tr>
    <tr><th class="{{ $c['th'] }}">{{ __('Antivirus detections') }}</th><td class="{{ $c['td'] }}">{{ $fmt($r['threats']['av']) }}</td>
        <th class="{{ $c['th'] }}">{{ __('Failed logins') }}</th><td class="{{ $c['td'] }}">{{ $fmt($r['threats']['logins']) }}</td></tr>
</table>
<p class="{{ $c['note'] }}">{{ __('Threat figures are the 24-hour summaries collected at the end of each day (:n days with data in this period); alerts are the exact alert history.', ['n' => $r['threats']['days_with_data']]) }}</p>

<h2 class="{{ $c['h2'] }}">{{ __('Alerts in the period') }}</h2>
<table class="{{ $c['table'] }}">
    <tr><th class="{{ $c['th'] }}">{{ __('Severity') }}</th><th class="{{ $c['th'] }}">{{ __('Alert') }}</th><th class="{{ $c['th'] }}">{{ __('Unit') }}</th><th class="{{ $c['th'] }}">{{ __('First / last seen') }}</th><th class="{{ $c['th'] }}">{{ __('State') }}</th></tr>
    @forelse ($r['alerts'] as $a)
        <tr><td class="{{ $c['td'] }}"><span class="{{ $sevc($a['severity']) }}">{{ $a['severity'] }}</span></td>
            <td class="{{ $c['td'] }}">{{ $a['title'] }}@if ($a['detail'])<br><span class="{{ $c['note'] }}">{{ $a['detail'] }}</span>@endif</td>
            <td class="{{ $c['td'] }}">{{ $a['unit'] }}</td>
            <td class="{{ $c['td'] }}">{{ $a['first_seen'] }}<br>{{ $a['last_seen'] }}</td>
            <td class="{{ $c['td'] }}">{{ $a['resolved'] ? __('resolved') . ' ' . $a['resolved'] : __('open') }}@if ($a['ack'])<br>{{ __('acknowledged') }}: {{ $a['ack'] }}@if ($a['ack_comment'])<br><i>{{ $a['ack_comment'] }}</i>@endif @endif</td></tr>
    @empty
        <tr><td class="{{ $c['td'] }}" colspan="5">{{ __('No alerts in this period.') }}</td></tr>
    @endforelse
</table>

@foreach ([['top_signatures', 'Top IDS signatures', 'Signature'], ['top_sources', 'Top IDS sources', 'Address'], ['top_apps', 'Top applications (Layer 7)', 'Application'], ['top_av', 'Antivirus detections', 'Detection'], ['top_logins', 'Failed-login sources', 'Address']] as [$k, $h, $col])
    <h2 class="{{ $c['h2'] }}">{{ __($h) }}</h2>
    <table class="{{ $c['table'] }}">
        <tr><th class="{{ $c['th'] }}">{{ __($col) }}</th><th class="{{ $c['th'] }}">{{ __('Count') }}</th><th class="{{ $c['th'] }}">{{ __('Units') }}</th></tr>
        @forelse ($r[$k] as $x)
            <tr><td class="{{ $c['td'] }}">{{ $x['name'] }}@if (!empty($x['extra']) && $k === 'top_apps') ({{ $x['extra'] }})@endif</td><td class="{{ $c['td'] }}">{{ $fmt($x['count']) }}</td><td class="{{ $c['td'] }}">{{ $x['unit_names'] }}</td></tr>
        @empty
            <tr><td class="{{ $c['td'] }}" colspan="3">{{ __('none') }}</td></tr>
        @endforelse
    </table>
@endforeach

<h2 class="{{ $c['h2'] }}">{{ __('Compliance now') }}</h2>
<table class="{{ $c['table'] }}">
    <tr><th class="{{ $c['th'] }}">{{ __('Firmware on baseline') }} {{ $r['baseline'] }}</th><td class="{{ $c['td'] }}">{{ $pct($r['compliance']['fw']) }}</td>
        <th class="{{ $c['th'] }}">{{ __('File integrity clean') }}</th><td class="{{ $c['td'] }}">{{ $pct($r['compliance']['integrity']) }}</td></tr>
    <tr><th class="{{ $c['th'] }}">{{ __('Configuration backup current') }}</th><td class="{{ $c['td'] }}">{{ $pct($r['compliance']['backup']) }}</td>
        <th class="{{ $c['th'] }}">{{ __('Certificate valid > 30 days') }}</th><td class="{{ $c['td'] }}">{{ $pct($r['compliance']['cert']) }}</td></tr>
    <tr><th class="{{ $c['th'] }}">{{ __('IDS/IPS running') }}</th><td class="{{ $c['td'] }}">{{ $pct($r['compliance']['ids']) }}</td>
        <th class="{{ $c['th'] }}">{{ __('Signatures current (≤ 7 days)') }}</th><td class="{{ $c['td'] }}">{{ $pct($r['compliance']['sig']) }}</td></tr>
</table>

<h2 class="{{ $c['h2'] }}">{{ __('Units') }}</h2>
<table class="{{ $c['table'] }}">
    <tr><th class="{{ $c['th'] }}">{{ __('Unit') }}</th><th class="{{ $c['th'] }}">{{ __('Group') }}</th><th class="{{ $c['th'] }}">{{ __('State') }}</th><th class="{{ $c['th'] }}">{{ __('Firmware') }}</th><th class="{{ $c['th'] }}">{{ __('Uptime in period') }}</th><th class="{{ $c['th'] }}">{{ __('IDS / AV / AI') }}</th><th class="{{ $c['th'] }}">{{ __('Signatures IDS / AV (days)') }}</th><th class="{{ $c['th'] }}">{{ __('Last backup') }}</th></tr>
    @foreach ($r['units'] as $u)
        @php $av = collect($r['availability'])->firstWhere('unit', $u['name']); @endphp
        <tr><td class="{{ $c['td'] }}">{{ $u['name'] }}</td><td class="{{ $c['td'] }}">{{ $u['company'] }}</td><td class="{{ $c['td'] }}">{{ $u['state'] }}</td>
            <td class="{{ $c['td'] }}">{{ $u['version'] ?? '-' }}</td><td class="{{ $c['td'] }}">{{ $av ? $av['uptime_pct'] . ' %' : '-' }}</td>
            <td class="{{ $c['td'] }}">{{ $u['ids'] ?? '-' }} / {{ $u['av'] ?? '-' }} / {{ $u['ai'] ?? '-' }}</td>
            <td class="{{ $c['td'] }}">{{ $u['ids_age'] ?? '-' }} / {{ $u['av_age'] ?? '-' }}</td><td class="{{ $c['td'] }}">{{ $u['backup'] }}</td></tr>
    @endforeach
</table>

<h2 class="{{ $c['h2'] }}">{{ __('Actions taken (audit trail)') }}</h2>
<table class="{{ $c['table'] }}">
    <tr><th class="{{ $c['th'] }}">{{ __('Time') }}</th><th class="{{ $c['th'] }}">{{ __('Action') }}</th><th class="{{ $c['th'] }}">{{ __('Unit') }}</th><th class="{{ $c['th'] }}">{{ __('What') }}</th><th class="{{ $c['th'] }}">{{ __('By') }}</th><th class="{{ $c['th'] }}">{{ __('Comment') }}</th></tr>
    @forelse ($r['audit'] as $x)
        <tr><td class="{{ $c['td'] }}">{{ $x['time'] }}</td><td class="{{ $c['td'] }}">{{ $x['event'] }}</td><td class="{{ $c['td'] }}">{{ $x['unit'] }}</td><td class="{{ $c['td'] }}">{{ $x['what'] }}</td><td class="{{ $c['td'] }}">{{ $x['user'] }} ({{ $x['role'] }})</td><td class="{{ $c['td'] }}">{{ $x['comment'] }}</td></tr>
    @empty
        <tr><td class="{{ $c['td'] }}" colspan="6">{{ __('No acknowledgement or application change in this period.') }}</td></tr>
    @endforelse
</table>
