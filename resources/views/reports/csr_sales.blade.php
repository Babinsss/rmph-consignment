@extends('reports.layout')

@section('content')
<div style="margin-bottom: 8px; padding: 6px 8px; background-color: #f8fafc; border: 1px solid #e2e8f0; font-size: 9px;">
    <strong>Charge Slips (Distinct):</strong> {{ number_format($totals['charge_slips']) }} &nbsp;|&nbsp;
    <strong>Charged Qty:</strong> {{ number_format($totals['charged_qty']) }} &nbsp;|&nbsp;
    <strong>Cash Qty:</strong> {{ number_format($totals['cash_qty']) }} &nbsp;|&nbsp;
    <strong>Total Dispensed:</strong> {{ number_format($totals['total_qty_dispensed']) }} &nbsp;|&nbsp;
    <strong>Charged Sales (PHP):</strong> {{ number_format($totals['charged_sales'], 2) }} &nbsp;|&nbsp;
    <strong>Cash Sales (PHP):</strong> {{ number_format($totals['cash_sales'], 2) }} &nbsp;|&nbsp;
    <strong>Total Sales (PHP):</strong> {{ number_format($totals['total_sales'], 2) }}
    <div style="margin-top: 3px; color: #475569;">
        <strong>Returns (Separate):</strong>
        {{ number_format($totals['return_slips']) }} slips &middot;
        {{ number_format($totals['return_qty'], 0) }} qty &middot;
        PHP {{ number_format($totals['return_amount'], 2) }}
    </div>
</div>

<table class="data">
    <thead>
        <tr>
            <th>Item</th>
            <th>Code</th>
            <th>Type</th>
            <th>Supplier</th>
            <th class="num">Price</th>
            <th class="num">Slips</th>
            <th class="num">Charged (Qty)</th>
            <th class="num">Cash (Qty)</th>
            <th class="num">Total Qty</th>
            <th class="num">Charged Sales</th>
            <th class="num">Cash Sales</th>
            <th class="num">Total Sales</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td>{{ $row->item_description }}</td>
                <td>{{ $row->cl2comb }}</td>
                <td>{{ $row->chrgcode }}</td>
                <td>{{ $row->supplier_name }}</td>
                <td class="num">{{ number_format((float) $row->unit_price, 2) }}</td>
                <td class="num">{{ number_format((int) $row->charge_slips) }}</td>
                <td class="num">{{ number_format((int) $row->charged_qty) }}</td>
                <td class="num">{{ number_format((int) $row->cash_qty) }}</td>
                <td class="num">{{ number_format((int) $row->total_qty_dispensed) }}</td>
                <td class="num">{{ number_format((float) $row->charged_sales, 2) }}</td>
                <td class="num">{{ number_format((float) $row->cash_sales, 2) }}</td>
                <td class="num">{{ number_format((float) $row->total_sales, 2) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="12" style="text-align:center;">No Central Supply records found for this period.</td>
            </tr>
        @endforelse
        <tr class="summary-row">
            <td colspan="5">TOTAL ({{ $rows->count() }} {{ $rows->count() === 1 ? 'row' : 'rows' }})</td>
            <td class="num">{{ number_format($totals['charge_slips']) }}</td>
            <td class="num">{{ number_format($totals['charged_qty']) }}</td>
            <td class="num">{{ number_format($totals['cash_qty']) }}</td>
            <td class="num">{{ number_format($totals['total_qty_dispensed']) }}</td>
            <td class="num">{{ number_format($totals['charged_sales'], 2) }}</td>
            <td class="num">{{ number_format($totals['cash_sales'], 2) }}</td>
            <td class="num">{{ number_format($totals['total_sales'], 2) }}</td>
        </tr>
    </tbody>
</table>
@endsection
