<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; margin: 16px; }
        .seal-rule { height: 2px; background-color: #0b2a6b; border-right: 110px solid #c81e2a; margin-bottom: 10px; }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; border-bottom: 1px solid #cbd5e1; padding-bottom: 8px; }
        .header-table td { border: none; vertical-align: middle; padding-bottom: 8px; }
        .logo-cell { width: 64px; }
        .logo-cell img { width: 54px; height: 54px; border-radius: 50%; border: 1px solid #cbd5e1; }
        .hospital-title { font-size: 14px; font-weight: bold; color: #0b2a6b; margin: 0; letter-spacing: 0.02em; }
        .hospital-sub { font-size: 9.5px; color: #475569; margin: 2px 0; }
        .report-title { font-size: 12px; font-weight: bold; color: #c81e2a; margin-top: 3px; text-transform: uppercase; }
        .meta { font-size: 9px; color: #475569; margin-bottom: 10px; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.data th { background-color: #0b2a6b; color: #ffffff; text-align: left; padding: 5px 6px; font-size: 8.5px; border: 1px solid #0b2a6b; }
        table.data td { padding: 4px 6px; border: 1px solid #e2e8f0; vertical-align: top; }
        table.data tr:nth-child(even) td { background-color: #f8fafc; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .badge-danger { color: #c81e2a; font-weight: bold; }
        .badge-warning { color: #b45309; font-weight: bold; }
        .badge-success { color: #047857; font-weight: bold; }
        .summary-row td { font-weight: bold; background-color: #eff4ff !important; color: #0b2a6b; border-top: 1px solid #0b2a6b; }
    </style>
</head>
<body>
    <div class="seal-rule"></div>
    <table class="header-table">
        <tr>
            <td class="logo-cell">
                @if (is_file(public_path('images/rmph-logo.jpg')))
                    <img src="{{ public_path('images/rmph-logo.jpg') }}" alt="RMPH Logo">
                @endif
            </td>
            <td>
                <div class="hospital-title">ROXAS MEMORIAL PROVINCIAL HOSPITAL</div>
                <div class="hospital-sub">Province of Capiz | Consignment Section (Medical Supplies &amp; Drugs &amp; Medicine)</div>
                <div class="report-title">{{ $title }}</div>
            </td>
        </tr>
    </table>
    <div class="meta">
        <strong>Filters:</strong> {{ $filterSummary }} &nbsp;|&nbsp;
        <strong>Generated:</strong> {{ $generatedAt }} &nbsp;|&nbsp;
        <strong>Prepared By:</strong> {{ $preparedBy }}
    </div>

    @yield('content')
</body>
</html>
