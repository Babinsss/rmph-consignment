@extends('reports.layout')

@section('content')
<table class="data">
    <thead>
        <tr>
            <th>Stock No.</th>
            <th>Description</th>
            <th>Category</th>
            <th>Unit</th>
            <th class="num">Stock on Hand</th>
            <th class="num">Reorder Pt.</th>
            <th>Status</th>
            <th class="num">Stock Value (PHP)</th>
        </tr>
    </thead>
    <tbody>
        @php $grandTotalUnits = 0; $grandTotalValue = 0; @endphp
        @forelse ($items as $item)
            @php
                $qty = $item->current_stock;
                $val = $item->stock_value;
                $grandTotalUnits += $qty;
                $grandTotalValue += $val;
                $status = $qty === 0 ? 'Out of Stock' : ($item->isLowStock() ? 'Low Stock' : 'In Stock');
                $cls = $qty === 0 ? 'badge-danger' : ($item->isLowStock() ? 'badge-warning' : 'badge-success');
            @endphp
            <tr>
                <td>{{ $item->stock_no }}</td>
                <td>{{ $item->description }}</td>
                <td>{{ $item->category->getLabel() }}</td>
                <td>{{ $item->unit }}</td>
                <td class="num">{{ number_format($qty) }}</td>
                <td class="num">{{ number_format($item->reorder_point) }}</td>
                <td class="{{ $cls }}">{{ $status }}</td>
                <td class="num">{{ number_format($val, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="8" style="text-align:center;">No items matched the selected filters.</td></tr>
        @endforelse
        <tr class="summary-row">
            <td colspan="4">TOTAL ({{ $items->count() }} items)</td>
            <td class="num">{{ number_format($grandTotalUnits) }}</td>
            <td></td>
            <td></td>
            <td class="num">{{ number_format($grandTotalValue, 2) }}</td>
        </tr>
    </tbody>
</table>
@endsection
