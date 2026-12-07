<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Consignment Replenishment Form - {{ $stockRequest->reference_no }}</title>
    <style>
        @page {
            size: 8.5in 13in portrait;
            margin: 0.25in;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 10.5px;
            color: #000;
            background-color: #525659;
            margin: 0;
            padding: 20px;
        }

        .print-toolbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 48px;
            background-color: #0b2a6b;
            border-bottom: 2px solid #c81e2a;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            z-index: 1000;
            font-family: Arial, sans-serif;
        }

        .btn-action {
            padding: 7px 14px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
        }

        .btn-print {
            background-color: #ffffff;
            color: #0b2a6b;
        }

        .btn-toggle {
            background-color: rgba(255, 255, 255, 0.14);
            color: #ffffff;
            border-color: rgba(255, 255, 255, 0.35);
        }

        .btn-toggle.active {
            background-color: #c81e2a;
            border-color: #c81e2a;
        }

        .btn-back {
            background-color: transparent;
            color: #e2e8f0;
            border-color: rgba(255, 255, 255, 0.35);
        }

        .paper-preview {
            background-color: #ffffff;
            width: 8.5in;
            min-height: 12.5in;
            margin: 56px auto 20px;
            padding: 0.25in;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
            display: flex;
            flex-direction: column;
        }

        .form-container {
            width: 100%;
            height: 5.85in;
            display: flex;
            flex-direction: column;
        }

        /* Header Box */
        .header-grid {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #000;
            table-layout: fixed;
        }

        .header-grid td {
            border: 1px solid #000;
            vertical-align: middle;
            padding: 2px 4px;
        }

        .header-logo-left {
            width: 13%;
            text-align: center;
        }

        .header-logo-left img {
            width: 52px;
            height: 52px;
            object-fit: contain;
            display: block;
            margin: 0 auto;
        }

        .header-title-cell {
            width: 61%;
            padding: 0 !important;
            vertical-align: top !important;
        }

        .title-top {
            border-bottom: 1px solid #000;
            padding: 3px 6px 8px;
            min-height: 40px;
        }

        .title-kicker {
            font-size: 9px;
            display: block;
            margin-bottom: 2px;
        }

        .title-main {
            font-size: 13.5px;
            font-weight: bold;
            text-align: center;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        .title-docno {
            padding: 3px 6px;
            font-size: 10.5px;
        }

        .header-rev-cell {
            width: 12%;
            text-align: center;
        }

        .rev-label {
            font-style: italic;
            font-size: 10.5px;
            display: block;
            margin-bottom: 2px;
        }

        .rev-num {
            font-size: 13px;
            font-weight: bold;
        }

        .header-logo-right {
            width: 14%;
            text-align: center;
        }

        .header-logo-right img {
            width: 36px;
            height: 36px;
            object-fit: contain;
            display: block;
            margin: 0 auto 1px;
        }

        .philhealth-label {
            font-size: 7.5px;
            line-height: 1.05;
            font-weight: normal;
            text-transform: uppercase;
        }

        /* Meta Row */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 4px;
            font-size: 10px;
        }

        .meta-table td {
            padding: 1px 0;
            vertical-align: bottom;
        }

        .meta-line {
            display: inline-block;
            border-bottom: 1px solid #000;
            min-height: 13px;
            padding: 0 4px 1px;
            font-weight: bold;
            text-transform: uppercase;
        }

        /* Items Table */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            flex-grow: 1;
        }

        .items-table th,
        .items-table td {
            border: 1px solid #000;
            padding: 2px 5px;
            font-size: 10px;
            height: 17px;
        }

        .items-table th {
            font-size: 11px;
            font-weight: bold;
            text-align: center;
            height: 20px;
        }

        .col-unit { width: 10%; text-align: center; }
        .col-desc { width: 58%; text-align: left; }
        .col-qty { width: 10%; text-align: center; }
        .col-served { width: 11%; text-align: center; }
        .col-unserved { width: 11%; text-align: center; }

        /* Signatories Tables */
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: -1px;
        }

        .sig-table th,
        .sig-table td {
            border: 1px solid #000;
            padding: 2px 4px;
            font-size: 9.5px;
            height: 15px;
        }

        .sig-table th {
            font-weight: bold;
            text-align: center;
            font-size: 10px;
            height: 17px;
        }

        .sig-row-label {
            text-align: center;
            font-size: 9px;
        }

        .sig-value {
            text-align: center;
            font-weight: bold;
            font-size: 9px;
            text-transform: uppercase;
        }

        .consignment-banner {
            background-color: #231f20;
            color: #ffffff;
            text-align: center;
            font-size: 10.5px;
            font-weight: bold;
            letter-spacing: 0.03em;
            padding: 2px 4px;
            border-left: 1px solid #000;
            border-right: 1px solid #000;
            text-transform: uppercase;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .cut-line {
            text-align: center;
            font-size: 10px;
            color: #64748b;
            height: 16px;
            line-height: 16px;
            margin: 6px 0;
            overflow: hidden;
            font-family: Arial, sans-serif;
        }

        @media print {
            html,
            body {
                background: none;
                padding: 0;
                margin: 0;
                height: auto;
                min-height: 0;
            }

            .print-toolbar {
                display: none !important;
            }

            .paper-preview {
                display: block;
                width: 100%;
                height: auto;
                min-height: 0;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }

            .paper-preview + .paper-preview {
                break-before: page;
                page-break-before: always;
            }

            .form-container {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="print-toolbar">
        <button type="button" onclick="window.print()" class="btn-action btn-print">Print Form (RMH-CON-F01)</button>
        <a href="{{ route('stock-requests.print', ['stockRequest' => $stockRequest, 'copies' => 1]) }}"
           class="btn-action btn-toggle {{ $copies === 1 ? 'active' : '' }}">1 Copy</a>
        <a href="{{ route('stock-requests.print', ['stockRequest' => $stockRequest, 'copies' => 2]) }}"
           class="btn-action btn-toggle {{ $copies === 2 ? 'active' : '' }}">2 Copies (Half-Sheet Pair)</a>
        <a href="{{ \App\Filament\Resources\StockRequests\StockRequestResource::getUrl('view', ['record' => $stockRequest]) }}"
           class="btn-action btn-back">Back to Request</a>
    </div>

    @php
        $maxItems = 10;
        $chunks = $stockRequest->items->isEmpty()
            ? collect([collect()])
            : $stockRequest->items->chunk($maxItems);

        if ($copies === 2 && $chunks->count() === 1) {
            $chunks = collect([$chunks->first(), $chunks->first()]);
        }

        $pages = $chunks->chunk(2);
        $isProcessed = ! $stockRequest->isPending();
    @endphp

    @foreach ($pages as $page)
        <div class="paper-preview">
            @foreach ($page as $chunk)
                <div class="form-container">
                    <table class="header-grid">
                        <tr>
                            <td class="header-logo-left">
                                @if (is_file(public_path('images/capiz.jpg')))
                                    <img src="{{ asset('images/capiz.jpg') }}" alt="Province of Capiz">
                                @endif
                            </td>
                            <td class="header-title-cell">
                                <div class="title-top">
                                    <span class="title-kicker">Document Title:</span>
                                    <div class="title-main">CONSIGNMENT REPLENISHMENT FORM</div>
                                </div>
                                <div class="title-docno">
                                    Document No:&nbsp;&nbsp;&nbsp;RMH-CON-F01
                                </div>
                            </td>
                            <td class="header-rev-cell">
                                <span class="rev-label">Rev No</span>
                                <span class="rev-num">00</span>
                            </td>
                            <td class="header-logo-right">
                                @if (is_file(public_path('images/rmph-logo.jpg')))
                                    <img src="{{ asset('images/rmph-logo.jpg') }}" alt="RMPH">
                                @endif
                                <div class="philhealth-label">PHILHEALTH<br>ACCREDITED</div>
                            </td>
                        </tr>
                    </table>

                    <table class="meta-table">
                        <tr>
                            <td style="width: 58%;">
                                Department/Section/Unit:
                                <span class="meta-line" style="width: 245px;">{{ $stockRequest->ward?->name }}</span>
                            </td>
                            <td style="width: 42%; text-align: right;">
                                <div style="margin-bottom: 2px;">
                                    Control Number:
                                    <span class="meta-line" style="width: 170px; text-align: center;">{{ $stockRequest->reference_no }}</span>
                                </div>
                                <div>
                                    Date:
                                    <span class="meta-line" style="width: 170px; text-align: center;">{{ $stockRequest->request_date?->format('M d, Y') }}</span>
                                </div>
                            </td>
                        </tr>
                    </table>

                    <table class="items-table">
                        <thead>
                            <tr>
                                <th class="col-unit">Unit</th>
                                <th class="col-desc">Description</th>
                                <th class="col-qty">Qty</th>
                                <th class="col-served">Served</th>
                                <th class="col-unserved">Unserved</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($chunk as $line)
                                @php
                                    $served = $isProcessed ? (int) $line->quantity_issued : null;
                                    $unserved = $isProcessed ? max(0, (int) $line->quantity_requested - (int) $line->quantity_issued) : null;
                                @endphp
                                <tr>
                                    <td class="col-unit" style="text-transform: uppercase;">{{ $line->item?->unit }}</td>
                                    <td class="col-desc">{{ $line->item?->description }}</td>
                                    <td class="col-qty" style="font-weight: bold;">{{ number_format((int) $line->quantity_requested) }}</td>
                                    <td class="col-served">{{ $served !== null ? number_format($served) : '' }}</td>
                                    <td class="col-unserved">{{ $unserved !== null ? number_format($unserved) : '' }}</td>
                                </tr>
                            @endforeach

                            @for ($i = $chunk->count(); $i < $maxItems; $i++)
                                <tr>
                                    <td class="col-unit"></td>
                                    <td class="col-desc"></td>
                                    <td class="col-qty"></td>
                                    <td class="col-served"></td>
                                    <td class="col-unserved"></td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>

                    <table class="sig-table">
                        <thead>
                            <tr>
                                <th style="width: 16%;"></th>
                                <th style="width: 28%;">Requested by:</th>
                                <th style="width: 28%;">Released by:</th>
                                <th style="width: 28%;">Received by:</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="sig-row-label">Signature</td>
                                <td></td>
                                <td></td>
                                <td></td>
                            </tr>
                            <tr>
                                <td class="sig-row-label">Printed Name</td>
                                <td class="sig-value">{{ $stockRequest->requester?->name }}</td>
                                <td class="sig-value">{{ $stockRequest->processor?->name }}</td>
                                <td></td>
                            </tr>
                            <tr>
                                <td class="sig-row-label">Designation</td>
                                <td></td>
                                <td></td>
                                <td></td>
                            </tr>
                            <tr>
                                <td class="sig-row-label">Date and Time</td>
                                <td class="sig-value" style="font-weight: normal;">{{ $stockRequest->created_at?->format('m/d/Y h:i A') }}</td>
                                <td class="sig-value" style="font-weight: normal;">{{ $stockRequest->processed_at?->format('m/d/Y h:i A') }}</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="consignment-banner">FOR CONSIGNMENT UNIT ONLY</div>

                    <table class="sig-table">
                        <thead>
                            <tr>
                                <th style="width: 34%;"></th>
                                <th style="width: 33%;">Encoded/Posted by:</th>
                                <th style="width: 33%;">Checked/Validated by:</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="sig-row-label">Signature</td>
                                <td></td>
                                <td></td>
                            </tr>
                            <tr>
                                <td class="sig-row-label">Printed Name</td>
                                <td></td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                @if ($loop->first && $page->count() > 1)
                    <div class="cut-line">- - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - -</div>
                @endif
            @endforeach
        </div>
    @endforeach
</body>
</html>
