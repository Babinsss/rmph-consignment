@extends('reports.layout')

@section('content')
<table class="data">
    <thead>
        <tr>
            <th>Date</th>
            <th>Ref #</th>
            <th>Type</th>
            <th>Ward / Patient</th>
            <th>Item</th>
            <th>Batch #</th>
            <th>Supplier</th>
            <th class="num">Qty Issued</th>
            <th class="num">Unit Cost</th>
            <th class="num">Total Cost</th>
        </tr>
    </thead>
    <tbody>
        @php $totalUnits = 0; $totalValue = 0; @endphp
        @forelse ($lines as $line)
            @php
                $totalUnits += $line->quantity;
                $totalValue += (float) $line->total_cost;
            @endphp
            <tr>
                <td>{{ $line->issuance?->issuance_date?->format('Y-m-d') }}</td>
                <td>{{ $line->issuance?->reference_no }}</td>
                <td>{{ $line->issuance?->recipient_type?->getLabel() }}</td>
                <td>{{ $line->issuance?->recipient_display }}</td>
                <td>{{ $line->item?->description }}</td>
                <td>{{ $line->stockBatch?->batch_number }}</td>
                <td>{{ $line->stockBatch?->supplier?->name }}</td>
                <td class="num">{{ number_format($line->quantity) }}</td>
                <td class="num">{{ number_format((float) $line->unit_cost, 2) }}</td>
                <td class="num">{{ number_format((float) $line->total_cost, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="10" style="text-align:center;">No issuances found for the selected filters.</td></tr>
        @endforelse
        <tr class="summary-row">
            <td colspan="7">TOTAL</td>
            <td class="num">{{ number_format($totalUnits) }}</td>
            <td></td>
            <td class="num">{{ number_format($totalValue, 2) }}</td>
        </tr>
    </tbody>
</table>
@endsection
