@extends('reports.layout')

@section('content')
@php
    $formatQty = static fn (float $qty): string => fmod($qty, 1.0) === 0.0
        ? number_format($qty, 0)
        : number_format($qty, 2);
@endphp

@if ($mode === 'supplier')
    @php
        $supplier = $payload['supplier'] ?? ['suppname' => 'Supplier'];
        $rows = $payload['rows'] ?? collect();
        $totals = $payload['totals'] ?? [];
    @endphp
    <div style="margin-bottom: 8px; padding: 6px 8px; background-color: #f8fafc; border: 1px solid #e2e8f0; font-size: 9px;">
        <strong>Supplier:</strong> {{ $supplier['suppname'] }} &nbsp;|&nbsp;
        <strong>Items:</strong> {{ number_format((int) ($totals['items'] ?? 0)) }} &nbsp;|&nbsp;
        <strong>Opening:</strong> {{ $formatQty((float) ($totals['opening_balance'] ?? 0)) }} &nbsp;|&nbsp;
        <strong>Received (In):</strong> {{ $formatQty((float) ($totals['received_qty'] ?? 0)) }} &nbsp;|&nbsp;
        <strong>Charged Out:</strong> {{ $formatQty((float) ($totals['charged_qty'] ?? 0)) }} &nbsp;|&nbsp;
        <strong>Returns (In):</strong> {{ $formatQty((float) ($totals['return_qty'] ?? 0)) }} &nbsp;|&nbsp;
        <strong>Cash / Adj (Out):</strong> {{ $formatQty((float) ($totals['cash_adj_out_qty'] ?? 0)) }} &nbsp;|&nbsp;
        <strong>Ending Balance:</strong> {{ $formatQty((float) ($totals['ending_balance'] ?? 0)) }}
    </div>

    <table class="data">
        <thead>
            <tr>
                <th>Item</th>
                <th>Code</th>
                <th>Type</th>
                <th class="num">Opening</th>
                <th class="num">Received</th>
                <th class="num">Charged Out</th>
                <th class="num">Returns</th>
                <th class="num">Cash / Adj Out</th>
                <th class="num">Ending Bal</th>
                <th class="num">Current CSSR</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->item_description }}</td>
                    <td>{{ $row->cl2comb }}</td>
                    <td>{{ $row->chrgcode }}</td>
                    <td class="num">{{ $formatQty((float) $row->opening_balance) }}</td>
                    <td class="num">{{ $formatQty((float) $row->received_qty) }}</td>
                    <td class="num">{{ $formatQty((float) $row->charged_qty) }}</td>
                    <td class="num">{{ $formatQty((float) $row->return_qty) }}</td>
                    <td class="num">{{ $formatQty((float) $row->cash_adj_out_qty) }}</td>
                    <td class="num"><strong>{{ $formatQty((float) $row->ending_balance) }}</strong></td>
                    <td class="num">{{ $formatQty((float) $row->current_stock) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" style="text-align:center;">No Central Supply items found for this supplier.</td>
                </tr>
            @endforelse
            @if ($rows->isNotEmpty())
                <tr class="summary-row">
                    <td colspan="3">TOTAL ({{ $rows->count() }} {{ $rows->count() === 1 ? 'item' : 'items' }})</td>
                    <td class="num">{{ $formatQty((float) ($totals['opening_balance'] ?? 0)) }}</td>
                    <td class="num">{{ $formatQty((float) ($totals['received_qty'] ?? 0)) }}</td>
                    <td class="num">{{ $formatQty((float) ($totals['charged_qty'] ?? 0)) }}</td>
                    <td class="num">{{ $formatQty((float) ($totals['return_qty'] ?? 0)) }}</td>
                    <td class="num">{{ $formatQty((float) ($totals['cash_adj_out_qty'] ?? 0)) }}</td>
                    <td class="num">{{ $formatQty((float) ($totals['ending_balance'] ?? 0)) }}</td>
                    <td class="num">{{ $formatQty((float) ($totals['current_stock'] ?? 0)) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
@else
    @php
        $item = $payload['item'];
        $movements = $payload['movements'] ?? collect();
        $totals = $payload['totals'] ?? [];
    @endphp
    <div style="margin-bottom: 8px; padding: 6px 8px; background-color: #f8fafc; border: 1px solid #e2e8f0; font-size: 9px;">
        <strong>Item:</strong> {{ $item->item_description }} ({{ $item->cl2comb }}) &nbsp;|&nbsp;
        <strong>Supplier:</strong> {{ $item->supplier_name }} &nbsp;|&nbsp;
        <strong>Type:</strong> {{ $item->chrgcode ?? 'CSR' }} &nbsp;|&nbsp;
        <strong>Current CSSR Stock:</strong> {{ $formatQty((float) $item->current_stock) }}
        <div style="margin-top: 3px; color: #334155;">
            <strong>Opening:</strong> {{ $formatQty((float) $payload['opening_balance']) }} &nbsp;|&nbsp;
            <strong>Deliveries:</strong> {{ $formatQty((float) ($totals['deliveries_qty'] ?? 0)) }} &nbsp;|&nbsp;
            <strong>Adj (+):</strong> {{ $formatQty((float) ($totals['manual_in_qty'] ?? 0)) }} &nbsp;|&nbsp;
            <strong>Returns (In):</strong> {{ $formatQty((float) ($totals['returns_qty'] ?? 0)) }} &nbsp;|&nbsp;
            <strong>Charged Out ({{ number_format((int) ($totals['charge_slips'] ?? 0)) }} slips):</strong> {{ $formatQty((float) ($totals['charged_out_qty'] ?? 0)) }} &nbsp;|&nbsp;
            <strong>Cash Out:</strong> {{ $formatQty((float) ($totals['cash_out_qty'] ?? 0)) }} &nbsp;|&nbsp;
            <strong>Other Adj (-):</strong> {{ $formatQty((float) ($totals['other_adj_out_qty'] ?? 0)) }} &nbsp;|&nbsp;
            <strong>Ending Balance:</strong> {{ $formatQty((float) $payload['ending_balance']) }}
        </div>
    </div>

    <table class="data">
        <thead>
            <tr>
                <th>Date &amp; Time</th>
                <th>Reference #</th>
                <th>Type</th>
                <th>From Whom Received / Patient / Remarks</th>
                <th>Patient ID</th>
                <th>Lot / Details</th>
                <th class="num">Qty In</th>
                <th class="num">Qty Out</th>
                <th class="num">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>-</td>
                <td>-</td>
                <td>Balance Forwarded</td>
                <td>Opening balance at start of period</td>
                <td></td>
                <td></td>
                <td class="num"></td>
                <td class="num"></td>
                <td class="num"><strong>{{ $formatQty((float) $payload['opening_balance']) }}</strong></td>
            </tr>
            @forelse ($movements as $m)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($m->movement_at)->format('Y-m-d H:i') }}</td>
                    <td>{{ $m->reference_no }}</td>
                    <td>{{ $m->movement_type }}</td>
                    <td>{{ $m->party_name }}</td>
                    <td>{{ $m->patient_code ?? '' }}</td>
                    <td>{{ $m->remarks }}</td>
                    <td class="num">{{ $m->quantity_in > 0 ? $formatQty((float) $m->quantity_in) : '' }}</td>
                    <td class="num">{{ $m->quantity_out > 0 ? $formatQty((float) $m->quantity_out) : '' }}</td>
                    <td class="num"><strong>{{ $formatQty((float) $m->balance_after) }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" style="text-align:center;">No Central Supply movements recorded for this item in the selected period.</td>
                </tr>
            @endforelse
            <tr class="summary-row">
                <td colspan="6">PERIOD TOTALS &amp; ENDING BALANCE</td>
                <td class="num">{{ $formatQty((float) ($totals['total_in_qty'] ?? 0)) }}</td>
                <td class="num">{{ $formatQty((float) ($totals['total_out_qty'] ?? 0)) }}</td>
                <td class="num">{{ $formatQty((float) $payload['ending_balance']) }}</td>
            </tr>
        </tbody>
    </table>
@endif
@endsection
