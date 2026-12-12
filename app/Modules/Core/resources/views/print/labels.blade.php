<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Localization::direction() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @php($w = (float) $template->width_mm)
    @php($h = (float) $template->height_mm)
    @php($qr = $template->barcode === 'qr')
    @php($textLines = max(1, collect($labels)->max(fn ($l) => count($l['lines'])) + 1))
    {{-- Barcode gets what the text lines leave; the label never grows past its size (one label per page on a roll). --}}
    @php($codeHeight = max(5, $h - 4 - $textLines * 3.2))
    <style>
        @page { margin: {{ $template->layout === 'roll' ? '0' : '7mm' }}; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 0; line-height: 0; margin: 0; color: #000; } /* no blank line box before the first label */
        .label { font-size: 6.5pt; }
        {{-- dompdf ignores box-sizing: the 1 mm padding is taken off the size. --}}
        .label { width: {{ $w - 2 }}mm; height: {{ $h - 2 }}mm; padding: 1mm; overflow: hidden; text-align: center; }
        .roll .next { page-break-before: always; }
        .label { page-break-inside: avoid; }
        .sheet { border-collapse: collapse; }
        .sheet td { vertical-align: top; padding: 0; }
        .code { width: {{ $qr ? min($codeHeight, $w - 2) : $w - 2 }}mm; height: {{ $codeHeight }}mm; display: block; margin: 0 auto; }
        .text { line-height: 3.2mm; height: 3.2mm; white-space: nowrap; overflow: hidden; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        @if (! $forPdf) body { padding: 12px; } .label { outline: 1px dashed #999; margin: 4px; display: inline-block; } @endif
    </style>
</head>
<body class="{{ $template->layout }}">{{-- no whitespace before the first label: dompdf would give it a line --}}@if ($template->layout === 'sheet')<table class="sheet" cellspacing="0">@foreach (array_chunk($labels, max(1, (int) $template->per_row)) as $row)<tr>@foreach ($row as $l)<td><div class="label"><img class="code" src="{{ $images[$l['code']] }}" alt="{{ $l['code'] }}"><div class="text mono">{{ $l['code'] }}</div>@foreach ($l['lines'] as $line)<div class="text">{{ $line }}</div>@endforeach</div></td>@endforeach</tr>@endforeach</table>@else{{ '' }}@foreach ($labels as $i => $l)<div @class(['label', 'next' => $i > 0])><img class="code" src="{{ $images[$l['code']] }}" alt="{{ $l['code'] }}"><div class="text mono">{{ $l['code'] }}</div>@foreach ($l['lines'] as $line)<div class="text">{{ $line }}</div>@endforeach</div>@endforeach{{ '' }}@endif</body>
</html>
