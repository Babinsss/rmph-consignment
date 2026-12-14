<?php

namespace App\Filament\Pages;

use App\Services\CsrSalesService;
use App\Services\CsrStockCardService;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class CsrStockCardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'CSR Stock Card';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Central Supply (CSR) Stock Card';

    protected static ?string $slug = 'csr-stock-card';

    protected string $view = 'filament.pages.csr-stock-card-page';

    public ?array $data = [];

    private ?array $cachedReport = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canAccessCsrStockCard();
    }

    public function mount(): void
    {
        $this->data = [
            'supplier' => null,
            'chrgcode' => null,
            'cl2comb' => null,
            'date_from' => now()->startOfMonth()->toDateString(),
            'date_to' => now()->endOfMonth()->toDateString(),
        ];

        $this->form->fill($this->data);
    }

    public function updatedData(): void
    {
        $this->cachedReport = null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Stock Card Filters (iHOMIS Central Supply)')
                    ->extraAttributes(['class' => 'rmph-filter-section'])
                    ->columns([
                        'default' => 1,
                        'sm' => 2,
                        'lg' => 12,
                    ])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('supplier')
                            ->label('Supplier')
                            ->placeholder('All Suppliers')
                            ->options(fn (Get $get): array => app(CsrStockCardService::class)->supplierOptions($get('chrgcode')))
                            ->searchable()
                            ->live()
                            ->columnSpan([
                                'default' => 1,
                                'sm' => 1,
                                'lg' => 3,
                            ])
                            ->afterStateUpdated(function (Set $set): void {
                                $set('cl2comb', null);
                                $this->cachedReport = null;
                            }),
                        Select::make('chrgcode')
                            ->label('Charge Type')
                            ->placeholder('All CSR')
                            ->options(CsrSalesService::CHARGE_CODE_LABELS)
                            ->native(false)
                            ->live()
                            ->columnSpan([
                                'default' => 1,
                                'sm' => 1,
                                'lg' => 2,
                            ])
                            ->afterStateUpdated(function (Set $set): void {
                                $set('cl2comb', null);
                                $this->cachedReport = null;
                            }),
                        Select::make('cl2comb')
                            ->label('Item (iHOMIS)')
                            ->placeholder('Select item or view supplier')
                            ->options(fn (Get $get): array => app(CsrStockCardService::class)->itemOptions($get('supplier'), $get('chrgcode')))
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => app(CsrStockCardService::class)->itemOptions($get('supplier'), $get('chrgcode'), $search))
                            ->getOptionLabelUsing(fn (?string $value): ?string => ! empty($value) ? app(CsrStockCardService::class)->findItemOptionLabel($value) : null)
                            ->searchable()
                            ->live()
                            ->columnSpan([
                                'default' => 1,
                                'sm' => 2,
                                'lg' => 3,
                            ]),
                        DatePicker::make('date_from')
                            ->label('From')
                            ->default(now()->startOfMonth()->toDateString())
                            ->live()
                            ->columnSpan([
                                'default' => 1,
                                'sm' => 1,
                                'lg' => 2,
                            ]),
                        DatePicker::make('date_to')
                            ->label('To')
                            ->default(now()->endOfMonth()->toDateString())
                            ->live()
                            ->columnSpan([
                                'default' => 1,
                                'sm' => 1,
                                'lg' => 2,
                            ]),
                    ]),
            ]);
    }

    public function selectItem(string $cl2comb): void
    {
        $this->data['cl2comb'] = $cl2comb;
        $this->form->fill($this->data);
        $this->cachedReport = null;
    }

    public function clearItem(): void
    {
        $this->data['cl2comb'] = null;
        $this->form->fill($this->data);
        $this->cachedReport = null;
    }

    public function hasInvalidDateRange(): bool
    {
        $from = $this->data['date_from'] ?? null;
        $to = $this->data['date_to'] ?? null;

        if (empty($from) || empty($to)) {
            return false;
        }

        return Carbon::parse((string) $to)->startOfDay()->lt(Carbon::parse((string) $from)->startOfDay());
    }

    public function getMode(): string
    {
        if (! empty($this->data['cl2comb'])) {
            return 'item';
        }

        if (! empty($this->data['supplier'])) {
            return 'supplier';
        }

        return 'empty';
    }

    public function getViewDataPayload(): array
    {
        if ($this->cachedReport !== null) {
            return $this->cachedReport;
        }

        $service = app(CsrStockCardService::class);
        $mode = $this->getMode();

        if ($mode === 'item') {
            return $this->cachedReport = [
                'mode' => 'item',
                'data' => $service->itemStockCard((string) $this->data['cl2comb'], $this->data ?? []),
            ];
        }

        if ($mode === 'supplier') {
            return $this->cachedReport = [
                'mode' => 'supplier',
                'data' => $service->supplierSummary((string) $this->data['supplier'], $this->data ?? []),
            ];
        }

        return $this->cachedReport = [
            'mode' => 'empty',
            'data' => [],
        ];
    }

    public function getDateRangeLabel(): string
    {
        [$start, $end] = app(CsrStockCardService::class)->resolveDateBounds($this->data ?? []);
        $endInclusive = $end->copy()->subDay();

        return $start->format('M d, Y').' - '.$endInclusive->format('M d, Y');
    }

    public function exportPdf(): StreamedResponse
    {
        abort_unless((bool) auth()->user()?->canAccessCsrStockCard(), 403);
        abort_if($this->hasInvalidDateRange(), 422, 'Invalid date range.');

        $payload = $this->getViewDataPayload();
        abort_if($payload['mode'] === 'empty', 422, 'Select an item or supplier first.');

        $dateLabel = $this->getDateRangeLabel();
        $filters = ['Period: '.$dateLabel];
        if (! empty($this->data['chrgcode'])) {
            $filters[] = 'Charge Type: '.$this->data['chrgcode'];
        }

        if ($payload['mode'] === 'item') {
            $card = $payload['data'];
            abort_if(empty($card['item']), 404, 'iHOMIS item not found.');
            $filename = $this->buildItemExportFilename($card['item'], 'pdf');
            $title = 'Central Supply (CSR) Stock Card (iHOMIS)';
        } else {
            $summary = $payload['data'];
            $supplierName = $summary['supplier']['suppname'] ?? 'Supplier';
            $filters[] = 'Supplier: '.$supplierName;
            $slug = Str::slug($supplierName.'-'.$dateLabel);
            $filename = "rmph-csr-supplier-stock-card-{$slug}.pdf";
            $title = 'Central Supply (CSR) Stock Card Summary by Supplier (iHOMIS)';
        }

        $pdf = Pdf::loadView('reports.csr_stock_card', [
            'title' => $title,
            'mode' => $payload['mode'],
            'payload' => $payload['data'],
            'dateRangeLabel' => $dateLabel,
            'filterSummary' => implode(' | ', $filters),
            'generatedAt' => now()->format('M d, Y h:i A'),
            'preparedBy' => auth()->user()?->name ?? 'Central Supply',
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless((bool) auth()->user()?->canAccessCsrStockCard(), 403);
        abort_if($this->hasInvalidDateRange(), 422, 'Invalid date range.');

        $payload = $this->getViewDataPayload();
        abort_if($payload['mode'] === 'empty', 422, 'Select an item or supplier first.');

        $dateLabel = $this->getDateRangeLabel();

        if ($payload['mode'] === 'item') {
            $card = $payload['data'];
            abort_if(empty($card['item']), 404, 'iHOMIS item not found.');
            $filename = $this->buildItemExportFilename($card['item'], 'csv');

            return response()->streamDownload(function () use ($card): void {
                $handle = fopen('php://output', 'w');
                fwrite($handle, "\xEF\xBB\xBF");
                fputcsv($handle, [
                    'Date & Time',
                    'Reference #',
                    'Type',
                    'Supplier / Patient / Remarks',
                    'Patient ID',
                    'Lot / Remarks',
                    'Unit Price',
                    'Qty In',
                    'Qty Out',
                    'Balance',
                ]);

                fputcsv($handle, [
                    '',
                    '',
                    'Balance Forwarded',
                    'Opening balance at start of period',
                    '',
                    '',
                    '',
                    '',
                    '',
                    $this->formatQty($card['opening_balance']),
                ]);

                foreach ($card['movements'] as $m) {
                    fputcsv($handle, [
                        $m->movement_at,
                        $m->reference_no,
                        $m->movement_type,
                        $m->party_name,
                        $m->patient_code ?? '',
                        $m->remarks,
                        $m->unit_price > 0 ? number_format((float) $m->unit_price, 2, '.', '') : '',
                        $m->quantity_in > 0 ? $this->formatQty($m->quantity_in) : '',
                        $m->quantity_out > 0 ? $this->formatQty($m->quantity_out) : '',
                        $this->formatQty($m->balance_after),
                    ]);
                }

                fclose($handle);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $summary = $payload['data'];
        $supplierName = $summary['supplier']['suppname'] ?? 'supplier';
        $slug = Str::slug($supplierName.'-'.$dateLabel);
        $filename = "rmph-csr-supplier-stock-card-{$slug}.csv";

        return response()->streamDownload(function () use ($summary): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Item Code',
                'Item Description',
                'Charge Type',
                'Supplier',
                'Opening Balance',
                'Received (In)',
                'Charged Dispensed',
                'Patient Returns',
                'Cash / Adj (Out)',
                'Total Out',
                'Ending Balance',
                'Current CSSR Stock',
            ]);

            foreach ($summary['rows'] as $row) {
                fputcsv($handle, [
                    $row->cl2comb,
                    $row->item_description,
                    $row->chrgcode,
                    $row->supplier_name,
                    $this->formatQty($row->opening_balance),
                    $this->formatQty($row->received_qty),
                    $this->formatQty($row->charged_qty),
                    $this->formatQty($row->return_qty),
                    $this->formatQty($row->cash_adj_out_qty),
                    $this->formatQty($row->total_out_qty),
                    $this->formatQty($row->ending_balance),
                    $this->formatQty($row->current_stock),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function buildItemExportFilename(object $item, string $extension): string
    {
        $raw = Str::ascii((string) ($item->item_description ?? $item->cl2comb));
        $cleaned = str_replace('"', '', $raw);
        $cleaned = preg_replace('/[\/\\\\:*?<>|%\x00-\x1F]+/', '-', $cleaned) ?? '';
        $cleaned = preg_replace('/\s+/', ' ', $cleaned) ?? '';
        $cleaned = trim($cleaned, ' .-');

        if ($cleaned === '') {
            $cleaned = Str::slug((string) ($item->cl2comb ?? 'csr-stock-card')) ?: 'csr-stock-card';
        }

        return Str::limit($cleaned, 120, '').".{$extension}";
    }

    private function formatQty(float $qty): string
    {
        return fmod($qty, 1.0) === 0.0
            ? (string) (int) $qty
            : number_format($qty, 2, '.', '');
    }
}
