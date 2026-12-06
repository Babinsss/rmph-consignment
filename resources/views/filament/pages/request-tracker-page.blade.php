<x-filament-panels::page>
    <div class="space-y-6">
        {{ $this->form }}

        @php
            $summary = $this->getTrackerData();
            $totals = $summary['totals'];
            $rows = $summary['rows'];
        @endphp

        <div class="rmph-summary-bar">
            <div class="flex flex-wrap items-center gap-6">
                <span>Period: <strong>{{ $this->getPeriodLabel() }}</strong></span>
                <span>Requests: <strong>{{ number_format($totals['requests']) }}</strong></span>
                <span>Requested: <strong>{{ number_format($totals['requested_qty']) }}</strong></span>
                <span>Issued: <strong>{{ number_format($totals['issued_qty']) }}</strong></span>
                <span>Pending: <strong>{{ number_format($totals['pending_qty']) }}</strong></span>
            </div>

            <x-filament::button
                wire:click="exportCsv"
                color="primary"
                size="sm"
                icon="heroicon-o-table-cells"
            >
                Export CSV
            </x-filament::button>
        </div>

        <div class="rmph-preview-card">
            <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-3">
                <span class="text-sm font-semibold text-primary-600">Item Breakdown</span>
                <span class="rmph-tabular text-xs font-medium text-slate-600">
                    {{ $rows->count() }} {{ $rows->count() === 1 ? 'item' : 'items' }}
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5 whitespace-nowrap">Stock #</th>
                            <th class="px-4 py-2.5 whitespace-nowrap">Item</th>
                            <th class="px-4 py-2.5 whitespace-nowrap">Category</th>
                            <th class="px-4 py-2.5 whitespace-nowrap">Unit</th>
                            <th class="px-4 py-2.5 text-right whitespace-nowrap">Requests</th>
                            <th class="px-4 py-2.5 text-right whitespace-nowrap">Requested</th>
                            <th class="px-4 py-2.5 text-right whitespace-nowrap">Issued</th>
                            <th class="px-4 py-2.5 text-right whitespace-nowrap">Pending</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $row)
                            @php
                                $categoryLabel = \App\Enums\ItemCategory::tryFrom((string) $row->category)?->getLabel() ?? (string) $row->category;
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="rmph-tabular px-4 py-2.5 whitespace-nowrap text-slate-600">{{ $row->stock_no ?? '-' }}</td>
                                <td class="min-w-48 px-4 py-2.5 font-medium text-slate-900">{{ $row->description }}</td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-slate-600">{{ $categoryLabel }}</td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-slate-600">{{ $row->unit }}</td>
                                <td class="rmph-tabular px-4 py-2.5 text-right whitespace-nowrap text-slate-800">{{ number_format((int) $row->request_count) }}</td>
                                <td class="rmph-tabular px-4 py-2.5 text-right font-semibold whitespace-nowrap text-primary-600">{{ number_format((int) $row->requested_qty) }}</td>
                                <td class="rmph-tabular px-4 py-2.5 text-right whitespace-nowrap text-emerald-700">{{ number_format((int) $row->issued_qty) }}</td>
                                <td class="rmph-tabular px-4 py-2.5 text-right whitespace-nowrap text-amber-700">{{ number_format((int) $row->pending_qty) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-sm text-slate-500">
                                    No requests found for this period.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
