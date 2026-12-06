<div class="rmph-summary-bar">
    <span>Lines: <strong>{{ $lines }}</strong></span>
    <div class="flex flex-wrap items-center gap-6">
        <span>Total Units: <strong>{{ number_format($units) }}</strong></span>
        @isset($totalCost)
            <span>Total Cost: <strong>PHP {{ number_format((float) $totalCost, 2) }}</strong></span>
        @endisset
    </div>
</div>
