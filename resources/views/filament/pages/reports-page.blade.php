<x-filament-panels::page>
    <div class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-3">
            @if ($this->canExport())
                <x-filament::button
                    tag="a"
                    :href="$this->getExportUrl('pdf')"
                    target="_blank"
                    color="danger"
                    icon="heroicon-o-document-arrow-down"
                >
                    Export PDF
                </x-filament::button>

                <x-filament::button
                    tag="a"
                    :href="$this->getExportUrl('csv')"
                    color="primary"
                    icon="heroicon-o-table-cells"
                >
                    Export CSV
                </x-filament::button>
            @elseif ($this->hasInvalidDateRange())
                <p class="text-sm font-medium text-danger-600">
                    End date must be on or after start date.
                </p>
            @else
                <p class="text-sm font-medium text-amber-700">
                    Select an item to preview and export its Stock Card.
                </p>
            @endif
        </div>

        @if ($this->canExport())
            @php $preview = $this->getPreviewData(); @endphp
            <div class="rmph-preview-card">
                <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-3">
                    <span class="text-sm font-semibold text-primary-600">Preview</span>
                    <span class="rmph-tabular text-xs font-medium text-slate-600">
                        {{ $preview['total'] }} {{ $preview['total'] === 1 ? 'record' : 'records' }}
                        @if ($preview['total'] > 20)
                            (showing first 20)
                        @endif
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                            <tr>
                                @foreach ($preview['columns'] as $col)
                                    <th class="px-4 py-2.5 whitespace-nowrap">{{ $col }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($preview['rows'] as $row)
                                <tr class="hover:bg-slate-50">
                                    @foreach ($row as $index => $cell)
                                        <td @class([
                                            'rmph-tabular px-4 py-2.5 text-slate-800',
                                            'whitespace-nowrap' => $index !== 1,
                                            'min-w-52 font-medium' => $index === 1,
                                        ])>
                                            {{ $cell }}
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($preview['columns']) }}" class="px-4 py-8 text-center text-sm text-slate-500">
                                        No matching records.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
