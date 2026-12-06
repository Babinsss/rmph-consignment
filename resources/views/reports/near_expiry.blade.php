@extends('reports.layout')

@section('content')
<table class="data">
    <thead>
        <tr>
            <th>Item</th>
            <th>Category</th>
            <th>Supplier</th>
            <th>Batch / Lot #</th>
            <th>Expiry Date</th>
            <th>Status</th>
            <th class="num">Remaining Qty</th>
            <th class="num">Unit Cost</th>
            <th class="num">Value at Risk</th>
        </tr>
    </thead>
    <tbody>
        @php $totalQty = 0; $totalVal = 0; @endphp
        @forelse ($batches as $batch)
            @php
                $val = (float) $batch->unit_cost * $batch->quantity_remaining;
                $totalQty += $batch->quantity_remaining;
                $totalVal += $val;
                $expired = $batch->isExpired();
            @endphp
            <tr>
                <td>{{ $batch->item?->description }}</td>
                <td>{{ $batch->item?->category?->getLabel() }}</td>
                <td>{{ $batch->supplier?->name }}</td>
                <td>{{ $batch->batch_number }}</td>
                <td>{{ $batch->expiry_date?->format('Y-m-d') }}</td>
                <td class="{{ $expired ? 'badge-danger' : 'badge-warning' }}">
                    {{ $expired ? 'Expired' : 'Near-Expiry (' . $batch->days_until_expiry . 'd)' }}
                </td>
                <td class="num">{{ number_format($batch->quantity_remaining) }}</td>
                <td class="num">{{ number_format((float) $batch->unit_cost, 2) }}</td>
                <td class="num">{{ number_format($val, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="9" style="text-align:center;">No expiring or expired batches within the selected window.</td></tr>
        @endforelse
        <tr class="summary-row">
            <td colspan="6">TOTAL ({{ $batches->count() }} batches)</td>
            <td class="num">{{ number_format($totalQty) }}</td>
            <td></td>
            <td class="num">{{ number_format($totalVal, 2) }}</td>
        </tr>
    </tbody>
</table>
@endsection
