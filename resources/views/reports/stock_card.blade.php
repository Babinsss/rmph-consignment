@extends('reports.layout')

@section('content')
<div class="meta">
    <strong>Item:</strong> {{ $item->description }} &nbsp;|&nbsp;
    <strong>Stock No.:</strong> {{ $item->stock_no ?? 'N/A' }} &nbsp;|&nbsp;
    <strong>Unit:</strong> {{ $item->unit }} &nbsp;|&nbsp;
    <strong>Category:</strong> {{ $item->category->getLabel() }} &nbsp;|&nbsp;
    <strong>Reorder Point:</strong> {{ number_format($item->reorder_point) }} &nbsp;|&nbsp;
    <strong>Current Stock:</strong> {{ number_format($item->current_stock) }}
</div>
<table class="data">
    <thead>
        <tr>
            <th>Date</th>
            <th>Reference #</th>
            <th>Movement Type</th>
            <th>From Whom Received / To Whom Issued</th>
            <th>Batch #</th>
            <th class="num">Received</th>
            <th class="num">Issued</th>
            <th class="num">Unit Cost</th>
            <th class="num">Balance</th>
            <th>Remarks</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($movements as $m)
            <tr>
                <td>{{ $m->movement_date?->format('Y-m-d') }}</td>
                <td>{{ $m->reference_no }}</td>
                <td>{{ $m->movement_type->getLabel() }}</td>
                <td>{{ $m->party_name }}</td>
                <td>{{ $m->stockBatch?->batch_number }}</td>
                <td class="num">{{ $m->quantity_in > 0 ? number_format($m->quantity_in) : '' }}</td>
                <td class="num">{{ $m->quantity_out > 0 ? number_format($m->quantity_out) : '' }}</td>
                <td class="num">{{ number_format((float) $m->unit_cost, 2) }}</td>
                <td class="num"><strong>{{ number_format($m->balance_after) }}</strong></td>
                <td>{{ $m->remarks }}</td>
            </tr>
        @empty
            <tr><td colspan="10" style="text-align:center;">No movements recorded for this item.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
