<x-filament-panels::page>
    <div class="space-y-6">
        {{ $this->form }}

        @php
            $invalidRange = $this->hasInvalidDateRange();
            $payload = $invalidRange ? ['mode' => 'empty', 'data' => []] : $this->getViewDataPayload();
            $mode = $payload['mode'];
            $data = $payload['data'];
            $formatQty = static fn (float $qty): string => fmod($qty, 1.0) === 0.0
                ? number_format($qty, 0)
                : number_format($qty, 2);
        @endphp

        @if ($invalidRange)
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                End date must be on or after start date.
            </div>
        @elseif ($mode === 'empty')
            <div class="rmph-preview-card px-4 py-8 text-center text-sm text-slate-600">
                Select a <strong>Supplier</strong> to view all its Central Supply items, or select an <strong>Item (iHOMIS)</strong> to view and print its Stock Card with patient-level dispensing history.
            </div>
        @else
            @if (! empty($data['error']))
                <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    {{ $data['error'] }}
                </div>
            @endif

            @if ($mode === 'supplier')
                @php
                    $supplier = $data['supplier'] ?? ['suppcode' => '', 'suppname' => ''];
                    $rows = $data['rows'] ?? collect();
                    $totals = $data['totals'] ?? [];
                @endphp

                <div class="rmph-preview-card">
                    <div class="flex flex-col gap-3 border-b border-slate-200 bg-white px-4 py-3.5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="min-w-0">
                            <div class="truncate text-base font-semibold text-primary-600">{{ $supplier['suppname'] }}</div>
                            <div class="rmph-tabular mt-0.5 text-xs text-slate-500">
                                {{ $this->getDateRangeLabel() }} &middot; {{ number_format((int) ($totals['items'] ?? 0)) }} {{ ((int) ($totals['items'] ?? 0)) === 1 ? 'item' : 'items' }}
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <x-filament::button
                                wire:click="exportPdf"
                                color="danger"
                                size="sm"
                                icon="heroicon-o-document-arrow-down"
                            >
                                Export PDF
                            </x-filament::button>
                            <x-filament::button
                                wire:click="exportCsv"
                                color="primary"
                                size="sm"
                                icon="heroicon-o-table-cells"
                            >
                                Export CSV
                            </x-filament::button>
                        </div>
                    </div>

                    <div class="rmph-tabular grid grid-cols-2 gap-x-6 gap-y-2 bg-slate-50 px-4 py-3 text-[13px] text-slate-600 md:grid-cols-4">
                        <span>Items: <strong class="text-primary-600">{{ number_format((int) ($totals['items'] ?? 0)) }}</strong></span>
                        <span>Opening: <strong class="text-primary-600">{{ $formatQty((float) ($totals['opening_balance'] ?? 0)) }}</strong></span>
                        <span>Received (In): <strong class="text-emerald-700">{{ $formatQty((float) ($totals['received_qty'] ?? 0)) }}</strong></span>
                        <span>Charged Out: <strong class="text-primary-600">{{ $formatQty((float) ($totals['charged_qty'] ?? 0)) }}</strong></span>
                        <span>Returns (In): <strong class="text-emerald-700">{{ $formatQty((float) ($totals['return_qty'] ?? 0)) }}</strong></span>
                        <span>Cash / Adj Out: <strong class="text-amber-700">{{ $formatQty((float) ($totals['cash_adj_out_qty'] ?? 0)) }}</strong></span>
                        <span>Ending Bal: <strong class="text-primary-600">{{ $formatQty((float) ($totals['ending_balance'] ?? 0)) }}</strong></span>
                        <span>Current Stock: <strong class="text-slate-900">{{ $formatQty((float) ($totals['current_stock'] ?? 0)) }}</strong></span>
                    </div>
                </div>

                <div class="rmph-preview-card">
                    <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-3">
                        <span class="text-sm font-semibold text-primary-600">
                            Supplier Central Supply Stock Summary (Read-Only iHOMIS)
                        </span>
                        <span class="rmph-tabular text-xs font-medium text-slate-600">
                            {{ $rows->count() }} {{ $rows->count() === 1 ? 'item' : 'items' }}
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                                <tr>
                                    <th class="py-2.5 pl-4 pr-3 whitespace-nowrap">Item</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Opening</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Received (In)</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Charged Out</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Returns (In)</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Cash / Adj (Out)</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Ending Bal</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Current Stock</th>
                                    <th class="py-2.5 pl-3 pr-4 text-right whitespace-nowrap">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($rows as $row)
                                    <tr wire:key="supplier-item-{{ md5($row->cl2comb) }}" class="hover:bg-slate-50">
                                        <td class="min-w-52 py-2.5 pl-4 pr-3">
                                            <div class="font-medium text-slate-900">{{ $row->item_description }}</div>
                                            <div class="rmph-tabular text-xs text-slate-500">
                                                {{ $row->cl2comb }}
                                                @if (! empty($row->chrgcode))
                                                    &middot; {{ $row->chrgcode }}
                                                @endif
                                            </div>
                                        </td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-slate-700">{{ $formatQty((float) $row->opening_balance) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-emerald-700">{{ $formatQty((float) $row->received_qty) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-slate-800">{{ $formatQty((float) $row->charged_qty) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-emerald-700">{{ $formatQty((float) $row->return_qty) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-amber-700">{{ $formatQty((float) $row->cash_adj_out_qty) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right font-semibold whitespace-nowrap text-primary-600">{{ $formatQty((float) $row->ending_balance) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-slate-900">{{ $formatQty((float) $row->current_stock) }}</td>
                                        <td class="py-2.5 pl-3 pr-4 text-right whitespace-nowrap">
                                            <x-filament::button
                                                wire:click="selectItem({{ \Illuminate\Support\Js::from($row->cl2comb) }})"
                                                color="gray"
                                                size="xs"
                                            >
                                                View Card
                                            </x-filament::button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="px-4 py-8 text-center text-sm text-slate-500">
                                            No Central Supply items found for this supplier.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if ($rows->isNotEmpty())
                                <tfoot class="border-t-2 border-slate-200 bg-slate-50 font-semibold text-slate-900">
                                    <tr>
                                        <td class="py-2.5 pl-4 pr-3">Total ({{ $rows->count() }} items)</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap">{{ $formatQty((float) ($totals['opening_balance'] ?? 0)) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-emerald-700">{{ $formatQty((float) ($totals['received_qty'] ?? 0)) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap">{{ $formatQty((float) ($totals['charged_qty'] ?? 0)) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-emerald-700">{{ $formatQty((float) ($totals['return_qty'] ?? 0)) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-amber-700">{{ $formatQty((float) ($totals['cash_adj_out_qty'] ?? 0)) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-primary-600">{{ $formatQty((float) ($totals['ending_balance'] ?? 0)) }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap">{{ $formatQty((float) ($totals['current_stock'] ?? 0)) }}</td>
                                        <td class="py-2.5 pl-3 pr-4"></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            @elseif ($mode === 'item' && ! empty($data['item']))
                @php
                    $item = $data['item'];
                    $movements = $data['movements'] ?? collect();
                    $totals = $data['totals'] ?? [];
                @endphp

                @if (! empty($data['warning']))
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        {{ $data['warning'] }}
                    </div>
                @endif

                <div class="rmph-preview-card">
                    <div class="flex flex-col gap-3 border-b border-slate-200 bg-white px-4 py-3.5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="min-w-0">
                            <div class="truncate text-base font-semibold text-primary-600">{{ $item->item_description }}</div>
                            <div class="rmph-tabular mt-0.5 text-xs text-slate-500">
                                {{ $item->cl2comb }} &middot; {{ $item->chrgcode ?? 'CSR' }} &middot; {{ $item->supplier_name }} &middot; {{ $this->getDateRangeLabel() }}
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            @if (! empty($this->data['supplier']))
                                <x-filament::button
                                    wire:click="clearItem"
                                    color="gray"
                                    size="sm"
                                    icon="heroicon-o-arrow-left"
                                >
                                    Supplier Summary
                                </x-filament::button>
                            @endif
                            <x-filament::button
                                wire:click="exportPdf"
                                color="danger"
                                size="sm"
                                icon="heroicon-o-document-arrow-down"
                            >
                                Export PDF
                            </x-filament::button>
                            <x-filament::button
                                wire:click="exportCsv"
                                color="primary"
                                size="sm"
                                icon="heroicon-o-table-cells"
                            >
                                Export CSV
                            </x-filament::button>
                        </div>
                    </div>

                    <div class="rmph-tabular grid grid-cols-2 gap-x-6 gap-y-2 bg-slate-50 px-4 py-3 text-[13px] text-slate-600 md:grid-cols-4">
                        <span>Opening Bal: <strong class="text-primary-600">{{ $formatQty((float) $data['opening_balance']) }}</strong></span>
                        <span>Deliveries / Adj (+): <strong class="text-emerald-700">{{ $formatQty((float) ($totals['deliveries_qty'] ?? 0) + (float) ($totals['manual_in_qty'] ?? 0)) }}</strong></span>
                        <span>Charged Out ({{ number_format((int) ($totals['charge_slips'] ?? 0)) }} slips): <strong class="text-primary-600">{{ $formatQty((float) ($totals['charged_out_qty'] ?? 0)) }}</strong></span>
                        <span>Returns (In): <strong class="text-emerald-700">{{ $formatQty((float) ($totals['returns_qty'] ?? 0)) }}</strong></span>
                        <span>Cash Out: <strong class="text-amber-700">{{ $formatQty((float) ($totals['cash_out_qty'] ?? 0)) }}</strong></span>
                        <span>Other Adj (-): <strong class="text-rose-700">{{ $formatQty((float) ($totals['other_adj_out_qty'] ?? 0)) }}</strong></span>
                        <span>Ending Bal: <strong class="text-primary-600">{{ $formatQty((float) $data['ending_balance']) }}</strong></span>
                        <span>Current CSSR Stock: <strong class="text-slate-900">{{ $formatQty((float) $item->current_stock) }}</strong></span>
                    </div>
                </div>

                <div class="rmph-preview-card">
                    <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-3">
                        <span class="text-sm font-semibold text-primary-600">
                            Central Supply Stock Card &mdash; {{ $this->getDateRangeLabel() }}
                        </span>
                        <span class="rmph-tabular text-xs font-medium text-slate-600">
                            {{ $movements->count() }} {{ $movements->count() === 1 ? 'movement' : 'movements' }}
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                                <tr>
                                    <th class="py-2.5 pl-4 pr-3 whitespace-nowrap">Date &amp; Time</th>
                                    <th class="px-3 py-2.5 whitespace-nowrap">Reference #</th>
                                    <th class="px-3 py-2.5 whitespace-nowrap">Type</th>
                                    <th class="px-3 py-2.5 whitespace-nowrap">Source / Patient</th>
                                    <th class="px-3 py-2.5 whitespace-nowrap">Lot / Details</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Qty In</th>
                                    <th class="px-3 py-2.5 text-right whitespace-nowrap">Qty Out</th>
                                    <th class="py-2.5 pl-3 pr-4 text-right whitespace-nowrap">Balance</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr class="bg-slate-50/70 font-medium text-slate-700">
                                    <td class="py-2.5 pl-4 pr-3 whitespace-nowrap">&mdash;</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">&mdash;</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">Balance Forwarded</td>
                                    <td class="px-3 py-2.5">Opening balance at start of period</td>
                                    <td class="px-3 py-2.5"></td>
                                    <td class="px-3 py-2.5 text-right"></td>
                                    <td class="px-3 py-2.5 text-right"></td>
                                    <td class="rmph-tabular py-2.5 pl-3 pr-4 text-right font-semibold text-slate-900">{{ $formatQty((float) $data['opening_balance']) }}</td>
                                </tr>

                                @forelse ($movements as $m)
                                    <tr class="hover:bg-slate-50">
                                        <td class="rmph-tabular py-2.5 pl-4 pr-3 whitespace-nowrap text-slate-700">
                                            {{ \Carbon\Carbon::parse($m->movement_at)->format('Y-m-d H:i') }}
                                        </td>
                                        <td class="rmph-tabular px-3 py-2.5 whitespace-nowrap text-slate-800">{{ $m->reference_no }}</td>
                                        <td class="px-3 py-2.5 whitespace-nowrap">
                                            @php
                                                $badgeClass = match ($m->category) {
                                                    'delivery', 'return', 'manual_in' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                                    'cash' => 'bg-amber-50 text-amber-800 border-amber-200',
                                                    'adj_out' => 'bg-rose-50 text-rose-700 border-rose-200',
                                                    default => 'bg-sky-50 text-sky-700 border-sky-200',
                                                };
                                            @endphp
                                            <span class="inline-flex rounded border px-1.5 py-0.5 text-xs font-medium {{ $badgeClass }}">
                                                {{ $m->movement_type }}
                                            </span>
                                        </td>
                                        <td class="min-w-52 px-3 py-2.5">
                                            <div class="font-medium text-slate-900">{{ $m->party_name }}</div>
                                            @if (! empty($m->patient_code))
                                                <div class="rmph-tabular text-xs text-slate-500">Patient ID: {{ $m->patient_code }}</div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-xs text-slate-600">{{ $m->remarks }}</td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-emerald-700">
                                            {{ $m->quantity_in > 0 ? $formatQty((float) $m->quantity_in) : '' }}
                                        </td>
                                        <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-rose-700">
                                            {{ $m->quantity_out > 0 ? $formatQty((float) $m->quantity_out) : '' }}
                                        </td>
                                        <td class="rmph-tabular py-2.5 pl-3 pr-4 text-right font-semibold whitespace-nowrap text-slate-900">
                                            {{ $formatQty((float) $m->balance_after) }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="px-4 py-8 text-center text-sm text-slate-500">
                                            No Central Supply movements recorded for this item in the selected period.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot class="border-t-2 border-slate-200 bg-slate-50 font-semibold text-slate-900">
                                <tr>
                                    <td class="py-2.5 pl-4 pr-3" colspan="5">Period Totals &amp; Ending Balance</td>
                                    <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-emerald-700">{{ $formatQty((float) ($totals['total_in_qty'] ?? 0)) }}</td>
                                    <td class="rmph-tabular px-3 py-2.5 text-right whitespace-nowrap text-rose-700">{{ $formatQty((float) ($totals['total_out_qty'] ?? 0)) }}</td>
                                    <td class="rmph-tabular py-2.5 pl-3 pr-4 text-right whitespace-nowrap text-primary-600">{{ $formatQty((float) $data['ending_balance']) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
