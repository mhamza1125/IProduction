{{--
    A designed print template (Y2). Every value is escaped: templates are data, never HTML.
    $s = normalised settings, $d = the document's data, $custom = custom fields shown.
--}}
@php
    $company = app(\App\Modules\Core\Services\Settings::class);
    $logo = $company->get('company.logo_path');
    $logoData = $s['logo'] !== 'none' && $logo && Storage::disk('public')->exists($logo)
        ? 'data:image/png;base64,'.base64_encode(Storage::disk('public')->get($logo)) : null;
    $align = ['left' => 'left', 'center' => 'center', 'right' => 'right'][$s['logo']] ?? 'left';
    $numeric = fn ($v) => is_string($v) && preg_match('/^-?[\d,]+(\.\d+)?$/', $v) === 1;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Localization::direction() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: {{ (int) $s['font_size'] }}px; color: #111; margin: 0; }
        .page { margin: 0 auto; }
        .head { width: 100%; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 10px; }
        .company { font-size: 1.5em; font-weight: bold; }
        .muted { color: #555; }
        .title { font-size: 1.4em; font-weight: bold; text-transform: uppercase; }
        table.meta { width: 100%; margin-bottom: 8px; border-collapse: collapse; }
        table.meta td { padding: 2px 4px 2px 0; vertical-align: top; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.lines th { background: #f0f0f0; text-align: left; font-size: .9em; text-transform: uppercase; }
        table.lines th, table.lines td { border: 1px solid #bbb; padding: 3px 5px; }
        .num { text-align: right; white-space: nowrap; }
        table.totals { margin-top: 6px; margin-left: auto; border-collapse: collapse; }
        table.totals td { padding: 2px 6px; font-weight: bold; }
        .terms { margin-top: 12px; white-space: pre-line; font-size: .92em; }
        table.signatures { width: 100%; margin-top: 46px; }
        table.signatures td { text-align: center; padding: 0 10px; }
        table.signatures span { display: block; border-top: 1px solid #111; padding-top: 4px; }
        .footer { margin-top: 18px; border-top: 1px solid #bbb; padding-top: 5px; font-size: .85em; color: #555; text-align: center; white-space: pre-line; }
        .toolbar { padding: 10px; text-align: right; background: #f5f5f5; border-bottom: 1px solid #ddd; }
        .toolbar a, .toolbar button { font: 13px Arial, sans-serif; padding: 6px 12px; margin-left: 6px; cursor: pointer; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
    @unless ($forPdf || ($preview ?? false))
        <div class="toolbar">
            <button type="button" data-print>{{ __('Print') }}</button>
            <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.querySelector('[data-print]').addEventListener('click', () => window.print());</script>
            <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">{{ __('Download PDF') }}</a>
        </div>
    @endunless
    <div class="page">
        <table class="head">
            <tr>
                <td style="text-align: {{ $align }}; vertical-align: top;">
                    @if ($logoData)<img src="{{ $logoData }}" alt="" style="height: 40px; margin-bottom: 4px;"><br>@endif
                    <div class="company">{{ $company->get('company.name') }}</div>
                    <div class="muted">{{ $company->get('company.address') }}</div>
                    <div class="muted">{{ collect([$company->get('company.phone'), $company->get('company.email')])->filter()->implode(' · ') }}</div>
                    @if ($s['header_text'] !== '')<div class="muted" style="white-space: pre-line;">{{ $s['header_text'] }}</div>@endif
                </td>
                <td style="text-align: right; vertical-align: top; width: 38%;">
                    <div class="title">{{ $d['heading'] }}</div>
                    <div>{{ $d['number'] }}</div>
                </td>
            </tr>
        </table>

        <table class="meta">
            <tr>
                <td style="width: 50%;">@foreach ($d['party'] as $line)<div style="{{ $loop->first ? 'font-weight: bold;' : '' }}">{{ $line }}</div>@endforeach</td>
                <td style="width: 50%;">
                    <table class="meta">
                        @foreach ($s['fields'] as $key)
                            @if (($d['fields'][$key] ?? '') !== '')
                                <tr><td class="muted">{{ __($fieldLabels[$key] ?? $key) }}</td><td>{{ $d['fields'][$key] }}</td></tr>
                            @endif
                        @endforeach
                        @foreach ($custom as $label => $value)
                            @if ($value !== '')<tr><td class="muted">{{ $label }}</td><td>{{ $value }}</td></tr>@endif
                        @endforeach
                    </table>
                </td>
            </tr>
        </table>

        @if ($d['lines'] !== [])
            <table class="lines">
                <thead><tr><th>#</th>@foreach ($s['columns'] as $col)<th>{{ __($columnLabels[$col] ?? $col) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($d['lines'] as $line)
                        <tr><td>{{ $loop->iteration }}</td>@foreach ($s['columns'] as $col)<td @class(['num' => $numeric($line[$col] ?? '')])>{{ $line[$col] ?? '' }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($s['show_totals'] && $d['totals'] !== [])
            <table class="totals">@foreach ($d['totals'] as $label => $value)<tr><td>{{ __($label) }}</td><td class="num">{{ $value }}</td></tr>@endforeach</table>
        @endif

        @if ($s['terms'] !== '')<div class="terms">{{ $s['terms'] }}</div>@endif

        @if ($s['signatures'] !== [])
            <table class="signatures"><tr>@foreach ($s['signatures'] as $label)<td><span>{{ $label }}</span></td>@endforeach</tr></table>
        @endif

        <div class="footer">@if ($s['footer_text'] !== ''){{ $s['footer_text'] }}
@endif{{ __('Printed') }} {{ \App\Support\Format::datetime(now()) }}@if (auth()->user()) {{ __('by') }} {{ auth()->user()->name }}@endif</div>
    </div>
</body>
</html>
