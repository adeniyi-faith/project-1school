@php
    // One design drives every card in the file: colours, size and layout come from the school's settings
    $d = $cards[0]['design'];
    $t = $d['template'];
    $fs = $d['font_size'] - ($t === 'compact' ? 1 : 0);
    $pad = $t === 'compact' ? '2px 3px' : '3px 4px';
    $font = $t === 'elegant' ? 'DejaVu Serif, serif' : 'DejaVu Sans, sans-serif';
@endphp
<style>
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    @page { margin: {{ $t === 'compact' ? '20px 22px' : '28px 30px' }}; }
    body { font-family: {{ $font }}; font-size: {{ $fs }}px; color: #1f2937; }
    .card { page-break-after: always; position: relative; @if($t === 'elegant') border: 3px double {{ $d['primary'] }}; padding: 12px 16px; @endif }
    .card:last-child { page-break-after: auto; }
    .muted { color: #6b7280; }
    .head { width: 100%; border-collapse: collapse; margin-bottom: 8px; @if($t === 'modern') border-bottom: 1px solid {{ $d['accent'] }}; @elseif($t === 'elegant') border-bottom: 3px double {{ $d['primary'] }}; @elseif($t === 'banner') background: {{ $d['primary'] }}; border-bottom: 4px solid {{ $d['accent'] }}; @else border-bottom: 2px solid {{ $d['primary'] }}; @endif padding-bottom: 6px; }
    @if($t === 'banner') .head td { padding: 6px 8px; color: #fff; } .head .muted { color: #e5e7eb; } .head td.logocell { background: #fff; padding: 3px; width: 62px; } @endif
    .head td { vertical-align: middle; }
    .head.center td { text-align: center; }
    .logo { width: {{ $t === 'compact' ? 48 : 62 }}px; height: {{ $t === 'compact' ? 48 : 62 }}px; }
    .school { font-size: {{ $fs + ($t === 'compact' ? 5 : 8) }}px; font-weight: bold; color: {{ $d['primary'] }}; margin: 0; @if($t === 'modern') letter-spacing: 0.5px; @endif @if($t === 'banner') color: #fff; @endif @if($t === 'elegant') letter-spacing: 1px; @endif }
    .title { text-align: center; font-size: {{ $fs + 2 }}px; font-weight: bold; letter-spacing: 1px; margin: 6px 0 8px; text-transform: uppercase;
        @if($t === 'modern') color: #fff; background: {{ $d['primary'] }}; padding: 4px; border-radius: 4px; @elseif($t === 'banner') color: #fff; background: {{ $d['accent'] }}; padding: 4px; @elseif($t === 'elegant') color: {{ $d['primary'] }}; letter-spacing: 3px; border-top: 1px solid {{ $d['primary'] }}; border-bottom: 1px solid {{ $d['primary'] }}; padding: 3px; @else color: {{ $d['primary'] }}; @endif }
    .note { text-align: center; color: #b91c1c; font-size: {{ $fs - 1 }}px; margin: -4px 0 8px; }
    table.grid { width: 100%; border-collapse: collapse; margin-bottom: {{ $t === 'compact' ? 5 : 8 }}px; }
    table.grid th { padding: {{ $pad }}; font-size: {{ $fs - 1 }}px; text-align: center;
        @if($t === 'modern') background: #f3f4f6; color: {{ $d['primary'] }}; border-bottom: 2px solid {{ $d['accent'] }}; @elseif($t === 'elegant') background: #faf7f0; color: {{ $d['primary'] }}; border-top: 2px solid {{ $d['primary'] }}; border-bottom: 2px solid {{ $d['primary'] }}; @elseif($t === 'banner') background: {{ $d['primary'] }}; color: #fff; border-bottom: 3px solid {{ $d['accent'] }}; @else background: {{ $d['primary'] }}; color: #fff; @endif }
    table.grid td { padding: {{ $pad }}; text-align: center;
        @if($t === 'modern' || $t === 'banner') border-bottom: 1px solid #e5e7eb; @elseif($t === 'elegant') border-bottom: 1px solid #e5e7eb; @else border: 1px solid #d1d5db; @endif }
    @if($t === 'modern') table.grid tr:nth-child(even) td { background: #fafafa; } @endif
    @if($t === 'banner') table.grid tr:nth-child(even) td { background: #f3f4f6; } @endif
    table.grid td.left, table.grid th.left { text-align: left; }
    table.info { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    table.info td { padding: 2px 4px; vertical-align: top; }
    table.info td.k { color: #6b7280; width: 11%; white-space: nowrap; }
    table.info td.v { font-weight: bold; width: 20%; white-space: nowrap; }
    .photo { width: 72px; height: 84px; border: 1px solid #d1d5db; }
    .box { border: 1px solid #d1d5db; padding: {{ $t === 'compact' ? '3px 5px' : '5px 7px' }}; margin-bottom: 6px; @if($t === 'modern') border-left: 3px solid {{ $d['accent'] }}; border-top: 0; border-right: 0; border-bottom: 0; background: #f9fafb; @endif @if($t === 'banner') border-left: 5px solid {{ $d['accent'] }}; border-top: 0; border-right: 0; border-bottom: 0; background: #f3f4f6; @endif @if($t === 'elegant') border-top: 2px solid {{ $d['accent'] }}; @endif }
    .box h4 { margin: 0 0 3px; font-size: {{ $fs - 1 }}px; text-transform: uppercase; color: {{ $d['primary'] }}; }
    .cols { width: 100%; border-collapse: collapse; }
    .cols > tbody > tr > td { vertical-align: top; padding: 0 3px; }
    .cols > tbody > tr > td:first-child { padding-left: 0; }
    .cols > tbody > tr > td:last-child { padding-right: 0; }
    .preview { position: absolute; top: 320px; left: 120px; font-size: 90px; color: #fca5a5; opacity: 0.35; transform: rotate(-30deg); white-space: nowrap; }
    .watermark { position: absolute; top: 260px; left: 50%; margin-left: -150px; width: 300px; opacity: 0.07; }
    .key { font-size: {{ $fs - 2 }}px; color: #4b5563; margin-top: 4px; }
    .footer { font-size: {{ $fs - 2 }}px; color: #6b7280; text-align: center; margin-top: 6px; }
    .signs { width: 100%; border-collapse: collapse; margin-top: {{ $t === 'compact' ? 6 : 12 }}px; }
    .signs td { vertical-align: bottom; text-align: center; padding: 0 6px; }
    .sigimg { height: 34px; max-width: 140px; }
    .stamp { height: 70px; }
    .line { max-width: 120px; margin: 0 auto; border-top: 1px solid #9ca3af; padding-top: 2px; font-size: {{ $fs - 2 }}px; color: #374151; }
    .owed { color: #b91c1c; font-weight: bold; }
</style>

@if($t === 'studio' || $t === 'tiles')
    @php
        // Mix a school colour with white (the PDF engine has no color-mix)
        $tint = function ($hex, $amount) {
            $rgb = sscanf($hex, '#%02x%02x%02x');
            return vsprintf('#%02x%02x%02x', array_map(fn ($c) => (int) round(255 - (255 - $c) * $amount), $rgb));
        };
        $soft = $tint($d['primary'], 0.08);
        $rule = $tint($d['primary'], 0.18);
    @endphp
@endif
@if($t === 'studio')
<style>
    .head { border-bottom: 0; border-top: 7px solid {{ $d['primary'] }}; }
    .head td { padding-top: 10px; }
    .school { font-size: {{ $fs + 11 }}px; }
    .title { text-align: left; font-size: {{ $fs + 5 }}px; letter-spacing: 0; text-transform: none; color: #111827; border-left: 6px solid {{ $d['accent'] }}; padding: 1px 0 1px 9px; }
    table.info { background: {{ $soft }}; }
    table.grid th { background: #fff; color: {{ $d['primary'] }}; border: 0; border-bottom: 2px solid #111827; }
    table.grid td { border: 0; border-bottom: 1px solid {{ $rule }}; padding: 4px; }
    table.grid.summary th { border: 0; border-top: 3px solid {{ $d['accent'] }}; background: {{ $soft }}; color: #4b5563; font-weight: normal; }
    table.grid.summary td { background: {{ $soft }}; border: 0; font-size: {{ $fs + 5 }}px; font-weight: bold; color: {{ $d['primary'] }}; }
    .box { border: 0; border-top: 2px solid {{ $d['primary'] }}; padding-left: 0; padding-right: 0; }
    .box h4 { text-transform: none; font-size: {{ $fs + 1 }}px; }
</style>
@elseif($t === 'tiles')
<style>
    .head { border-bottom: 0; background: {{ $soft }}; }
    .head td { padding: 8px 10px; }
    .title { background: {{ $d['primary'] }}; color: #fff; border-radius: 12px; padding: 5px 10px; width: 70%; margin-left: auto; margin-right: auto; }
    table.info { border: 1px solid {{ $rule }}; }
    table.grid th { background: {{ $soft }}; color: {{ $d['primary'] }}; border: 0; border-bottom: 2px solid {{ $d['primary'] }}; }
    table.grid td { border: 0; border-bottom: 1px solid {{ $rule }}; }
    table.grid tr:nth-child(even) td { background: {{ $tint($d['primary'], 0.035) }}; }
    table.grid.summary { border-collapse: separate; border-spacing: 4px 0; }
    table.grid.summary th { border: 0; border-radius: 8px 8px 0 0; background: {{ $d['primary'] }}; color: #fff; }
    table.grid.summary td { background: {{ $soft }}; border: 0; border-bottom: 3px solid {{ $d['accent'] }}; border-radius: 0 0 8px 8px; font-size: {{ $fs + 3 }}px; padding: 6px 3px; }
    .box { border: 1px solid {{ $rule }}; border-radius: 8px; background: {{ $soft }}; }
</style>
@endif
