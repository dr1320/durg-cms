{{-- DURG-CMS 3.1 alert mail (HTML). Every value is escaped with {{ }}. --}}
@php
    $L = [
        'en' => ['critical' => 'Critical alert', 'high' => 'New high alerts', 'digest' => 'Daily summary of open warnings',
                 'resolved' => 'Alerts resolved', 'unit' => 'Firewall', 'first' => 'First seen', 'todo' => 'What to do',
                 'open' => 'Open in DURG-CMS', 'footer' => 'This mail was sent by DURG-CMS. Do not reply.'],
        'hi' => ['critical' => 'गंभीर अलर्ट', 'high' => 'नए उच्च प्राथमिकता अलर्ट', 'digest' => 'खुली चेतावनियों का दैनिक सारांश',
                 'resolved' => 'अलर्ट का समाधान हो गया', 'unit' => 'फ़ायरवॉल', 'first' => 'पहली बार देखा गया', 'todo' => 'क्या करें',
                 'open' => 'DURG-CMS में खोलें', 'footer' => 'यह मेल DURG-CMS द्वारा भेजा गया है। कृपया उत्तर न दें।'],
    ];
    $langs = $language === 'both' ? ['en', 'hi'] : [$language === 'hi' ? 'hi' : 'en'];
    $label = fn ($k) => implode(' / ', array_map(fn ($l) => $L[$l][$k], $langs));
    $colors = ['critical' => ['#FEE2E2', '#B91C1C'], 'high' => ['#FFEDD5', '#9A3412'], 'warning' => ['#FEF3C7', '#92400E']];
@endphp
<!doctype html>
<html lang="{{ $langs[0] }}">
<body style="margin:0;background:#EEF2F7;font-family:Arial,Helvetica,sans-serif;color:#0F172A">
<div style="max-width:640px;margin:0 auto;padding:20px">
    <div style="background:#0B2D5B;color:#FFFFFF;padding:14px 18px;border-radius:10px 10px 0 0;font-weight:bold">DURG-CMS · {{ $label($kind) }}</div>
    <div style="background:#FFFFFF;padding:18px;border-radius:0 0 10px 10px">
        @foreach ($items as $it)
            @php $c = $colors[$it['severity']] ?? ['#F1F5F9', '#334155']; @endphp
            <div style="padding:12px 0;border-bottom:1px solid #E2E8F0">
                <span style="display:inline-block;background:{{ $c[0] }};color:{{ $c[1] }};font-weight:bold;font-size:12px;padding:3px 8px;border-radius:6px">{{ strtoupper($it['severity']) }}</span>
                <div style="font-size:16px;font-weight:bold;margin:8px 0 4px">{{ $it['title'] }}</div>
                @if (!empty($it['detail']))<div style="font-size:14px;color:#334155">{{ $it['detail'] }}</div>@endif
                <div style="font-size:13px;color:#475569;margin-top:6px">{{ $label('unit') }}: <strong>{{ $it['unit'] }}</strong>@if (!empty($it['company'])) ({{ $it['company'] }})@endif · {{ $label('first') }}: {{ $it['first_seen'] }}</div>
                @if (!empty($it['advice']) && $kind !== 'resolved')<div style="font-size:14px;margin-top:6px"><strong>{{ $label('todo') }}:</strong> {{ $it['advice'] }}</div>@endif
                @if (!empty($it['url']))<div style="margin-top:8px"><a href="{{ $it['url'] }}" style="color:#1D4ED8">{{ $label('open') }}</a></div>@endif
            </div>
        @endforeach
        <p style="font-size:12px;color:#475569;margin:14px 0 0">{{ $label('footer') }}</p>
    </div>
</div>
</body>
</html>
