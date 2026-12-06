@extends('reports.layout')

@section('content')
<table class="data">
    <thead>
        <tr>
            <th>Date</th>
            <th>DR Number</th>
            <th>Supplier</th>
            <th>Item</th>
            <th>Batch / Lot #</th>
            <th>Expiry</th>
            <th class="num">Received</th>
            <th class="num">Remaining</th>
            <th class="num">Unit Cost</th>
            <th class="num">Total Cost</th>
        </tr>
    </thead>
    <tbody>
        @php $totalUnits = 0; $totalValue = 0; @endphp
        @forelse ($deliveries as $delivery)
            @foreach ($delivery->stockBatches as $batch)
                @php
                    $lineTotal = (float) $batch->unit_cost * $batch->quantity_received;
                    $totalUnits += $batch->quantity_received;
                    $totalValue += $lineTotal;
                @endphp
                <tr>
                    <td>{{ $delivery->delivery_date?->format('Y-m-d') }}</td>
                    <td>{{ $delivery->dr_number }}</td>
                    <td>{{ $delivery->supplier?->name }}</td>
                    <td>{{ $batch->item?->description }}</td>
                    <td>{{ $batch->batch_number }}</td>
                    <td>{{ $batch->expiry_date?->format('Y-m-d') ?? 'No Expiry' }}</td>
                    <td class="num">{{ number_format($batch->quantity_received) }}</td>
                    <td class="num">{{ number_format($batch->quantity_remaining) }}</td>
                    <td class="num">{{ number_format((float) $batch->unit_cost, 2) }}</td>
                    <td class="num">{{ number_format($lineTotal, 2) }}</td>
                </tr>
            @endforeach
        @empty
            <tr><td colspan="10" style="text-align:center;">No deliveries found for the selected filters.</td></tr>
        @endforelse
        <tr class="summary-row">
            <td colspan="6">TOTAL</td>
            <td class="num">{{ number_format($totalUnits) }}</td>
            <td></td>
            <td></td>
            <td class="num">{{ number_format($totalValue, 2) }}</td>
        </tr>
    </tbody>
</table>
@endsection
