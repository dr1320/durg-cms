{{-- DURG-CMS 3.1 alert mail (plain text) --}}
DURG-CMS - {{ ['critical' => 'Critical alert', 'high' => 'New high alerts', 'digest' => 'Daily summary of open warnings', 'resolved' => 'Alerts resolved'][$kind] ?? 'Alerts' }}

@foreach ($items as $it)
[{{ strtoupper($it['severity']) }}] {{ $it['title'] }}
@if (!empty($it['detail'])){{ $it['detail'] }}
@endif
Firewall: {{ $it['unit'] }}@if (!empty($it['company'])) ({{ $it['company'] }})@endif · first seen {{ $it['first_seen'] }}
@if (!empty($it['advice']) && $kind !== 'resolved')What to do: {{ $it['advice'] }}
@endif
@if (!empty($it['url'])){{ $it['url'] }}
@endif

@endforeach
This mail was sent by DURG-CMS. Do not reply.
