<x-filament-panels::page>
    <div class="space-y-6">
        {{ $this->form }}

        @php
            $summary = $this->getReportData();
            $totals = $summary['totals'];
            $rows = $summary['rows'];
            $canEditCash = in_array($this->data['period'] ?? 'day', ['day', 'month'], true);
        @endphp

        @if (! empty($summary['error']))
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                {{ $summary['error'] }}
            </div>
        @endif

        <div class="rmph-summary-bar flex-col items-stretch sm:flex-row sm:items-center">
            <div class="grid flex-1 grid-cols-2 gap-x-6 gap-y-2 md:grid-cols-4">
                <span>Period: <strong>{{ $this->getPeriodLabel() }}</strong></span>
                <span>Slips: <strong>{{ number_format($totals['charge_slips']) }}</strong></span>
                <span>Charged Qty: <strong>{{ number_format($totals['charged_qty']) }}</strong></span>
                <span>Cash Qty: <strong>{{ number_format($totals['cash_qty']) }}</strong></span>
                <span>Dispensed: <strong>{{ number_format($totals['total_qty_dispensed']) }}</strong></span>
                <span>Charged Sales: <strong>&#8369;{{ number_format($totals['charged_sales'], 2) }}</strong></span>
                <span>Cash Sales: <strong>&#8369;{{ number_format($totals['cash_sales'], 2) }}</strong></span>
                <span>Total Sales: <strong>&#8369;{{ number_format($totals['total_sales'], 2) }}</strong></span>
            </div>

            <div class="shrink-0 self-start sm:self-center">
                <x-filament::button
                    wire:click="exportPdf"
                    color="primary"
                    size="sm"
                    icon="heroicon-o-document-arrow-down"
                >
                    Export PDF
                </x-filament::button>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-xs text-slate-600">
            <div>
                <span class="font-semibold text-slate-700">Returns (Separate):</span>
                <span class="rmph-tabular ml-1">
                    {{ number_format($totals['return_slips']) }} slips &middot;
                    {{ number_format($totals['return_qty'], 0) }} qty &middot;
                    &#8369;{{ number_format($totals['return_amount'], 2) }}
                </span>
            </div>
            <div>
                @if ($canEditCash)
                    Edit <strong>Cash Qty</strong> inline; press Enter or click outside to save.
                @else
                    Showing summed <strong>Cash Qty</strong> entries. Switch Period to <strong>Specific Day</strong> or <strong>Specific Month</strong> to edit.
                @endif
            </div>
        </div>

        <div class="rmph-preview-card">
            <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-3">
                <span class="text-sm font-semibold text-primary-600">CSR Sales &amp; Charge Slip Breakdown (Read-Only iHOMIS)</span>
                <span class="rmph-tabular text-xs font-medium text-slate-600">
                    {{ $rows->count() }} {{ $rows->count() === 1 ? 'row' : 'rows' }}
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                        <tr>
                            <th class="py-2.5 pl-4 pr-3 whitespace-nowrap">Item</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">Supplier</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Price</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Slips</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Charged Qty</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Cash Qty</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Dispensed</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Charged Sales</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">Cash Sales</th>
                            <th class="py-2.5 pl-3 pr-4 text-right whitespace-nowrap">Total Sales</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $row)
                            <tr wire:key="csr-row-{{ md5($row->row_key) }}" class="hover:bg-slate-50">
                                <td class="min-w-52 py-2.5 pl-4 pr-3">
                                    <div class="font-medium text-slate-900">{{ $row->item_description }}</div>
                                    <div class="rmph-tabular text-xs text-slate-500">
                                        {{ $row->cl2comb }}
                                        @if (! empty($row->chrgcode))
                                            &middot; {{ $row->chrgcode }}
                                        @endif
                                    </div>
                                </td>
                                <td class="max-w-36 px-3 py-2.5 text-slate-600">{{ $row->supplier_name }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-slate-700">&#8369;{{ number_format((float) $row->unit_price, 2) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-slate-700">{{ number_format((int) $row->charge_slips) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-slate-800">{{ number_format((int) $row->charged_qty) }}</td>
                                <td class="rmph-tabular py-2.5 text-right whitespace-nowrap {{ $canEditCash ? 'pl-2 pr-1' : 'px-3' }}">
                                    @if ($canEditCash)
                                        <input
                                            type="number"
                                            min="0"
                                            step="1"
                                            aria-label="Cash Qty for {{ $row->item_description }}"
                                            value="{{ (int) $row->cash_qty }}"
                                            wire:change="saveRowCashQty({{ \Illuminate\Support\Js::from($row->row_key) }}, $event.target.value)"
                                            class="rmph-tabular rmph-qty-input w-16 rounded-md border border-slate-300 bg-white px-[7px] py-1 text-right text-sm text-slate-900 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 focus:outline-none"
                                        />
                                    @else
                                        <span class="text-slate-800">{{ number_format((int) $row->cash_qty) }}</span>
                                    @endif
                                </td>
                                <td class="rmph-tabular px-3 py-2.5 text-right font-semibold whitespace-nowrap text-primary-600">{{ number_format((int) $row->total_qty_dispensed) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-slate-800">&#8369;{{ number_format((float) $row->charged_sales, 2) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-emerald-700">&#8369;{{ number_format((float) $row->cash_sales, 2) }}</td>
                                <td class="rmph-tabular py-2.5 pl-3 pr-4 text-right font-semibold whitespace-nowrap text-slate-900">&#8369;{{ number_format((float) $row->total_sales, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-4 py-8 text-center text-sm text-slate-500">
                                    No Central Supply records found for this period.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($rows->isNotEmpty())
                        <tfoot class="border-t-2 border-slate-200 bg-slate-50 font-semibold text-slate-900">
                            <tr>
                                <td class="py-2.5 pl-4 pr-3" colspan="3">Total</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap">{{ number_format($totals['charge_slips']) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap">{{ number_format($totals['charged_qty']) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap">{{ number_format($totals['cash_qty']) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-primary-600">{{ number_format($totals['total_qty_dispensed']) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap">&#8369;{{ number_format($totals['charged_sales'], 2) }}</td>
                                <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-emerald-700">&#8369;{{ number_format($totals['cash_sales'], 2) }}</td>
                                <td class="rmph-tabular py-2.5 pl-3 pr-4 text-right whitespace-nowrap">&#8369;{{ number_format($totals['total_sales'], 2) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
