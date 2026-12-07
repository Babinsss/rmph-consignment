<?php

namespace App\Filament\Pages;

use App\Services\CsrSalesService;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class CsrSalesReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'CSR Sales & Slips';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'CSR Sales & Charge Slips';

    protected static ?string $slug = 'csr-sales-report';

    protected string $view = 'filament.pages.csr-sales-report-page';

    public ?array $data = [];

    private ?array $cachedReport = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canAccessCsrSalesReport();
    }

    public function mount(): void
    {
        $this->data = [
            'period' => 'day',
            'date' => now()->toDateString(),
            'time_from' => null,
            'time_to' => null,
            'month' => (int) now()->month,
            'year' => (int) now()->year,
            'chrgcode' => null,
            'supplier' => null,
            'search' => null,
        ];

        $this->form->fill($this->data);
    }

    public function updatedData(): void
    {
        $this->cachedReport = null;
    }

    public function form(Schema $schema): Schema
    {
        $years = range((int) now()->year - 5, (int) now()->year + 1);
        $yearOptions = array_combine($years, $years);
        $monthOptions = collect(range(1, 12))
            ->mapWithKeys(fn (int $m): array => [$m => Carbon::createFromDate(2026, $m, 1)->format('F')])
            ->all();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Period & Scope')
                    ->columns([
                        'default' => 1,
                        'sm' => 2,
                        'lg' => 4,
                    ])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('period')
                            ->label('Period')
                            ->options([
                                'day' => 'Specific Day',
                                'month' => 'Specific Month',
                                'year' => 'Specific Year',
                            ])
                            ->default('day')
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->required(),
                        DatePicker::make('date')
                            ->label('Date')
                            ->default(now())
                            ->live()
                            ->visible(fn (Get $get): bool => ($get('period') ?? 'day') === 'day'),
                        TimePicker::make('time_from')
                            ->label('Time From')
                            ->seconds(false)
                            ->live()
                            ->visible(fn (Get $get): bool => ($get('period') ?? 'day') === 'day'),
                        TimePicker::make('time_to')
                            ->label('Time To')
                            ->seconds(false)
                            ->live()
                            ->visible(fn (Get $get): bool => ($get('period') ?? 'day') === 'day'),
                        Select::make('month')
                            ->label('Month')
                            ->options($monthOptions)
                            ->default((int) now()->month)
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->visible(fn (Get $get): bool => ($get('period') ?? 'day') === 'month'),
                        Select::make('year')
                            ->label('Year')
                            ->options($yearOptions)
                            ->default((int) now()->year)
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->visible(fn (Get $get): bool => in_array($get('period') ?? 'day', ['month', 'year'], true)),
                        Select::make('chrgcode')
                            ->label('Charge Type')
                            ->placeholder('All CSR')
                            ->options(CsrSalesService::CHARGE_CODE_LABELS)
                            ->native(false)
                            ->live(),
                        Select::make('supplier')
                            ->label('Supplier')
                            ->placeholder('All Suppliers')
                            ->options(fn (): array => $this->getReportData()['suppliers'])
                            ->searchable()
                            ->live(),
                        TextInput::make('search')
                            ->label('Item')
                            ->placeholder('Code or description')
                            ->live(onBlur: true),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add_cash_item')
                ->label('Add Cash Item')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('primary')
                ->visible(fn (): bool => $this->resolveCashEntryTarget() !== null)
                ->form([
                    Select::make('cl2comb')
                        ->label('CSR Item (iHOMIS)')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => app(CsrSalesService::class)->searchCatalogItems($search))
                        ->getOptionLabelUsing(function (?string $value): ?string {
                            if (empty($value)) {
                                return null;
                            }
                            $item = app(CsrSalesService::class)->findCatalogItem($value);

                            return $item ? "{$item->item_description} ({$item->supplier_name})" : $value;
                        })
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            if (empty($state)) {
                                return;
                            }
                            $item = app(CsrSalesService::class)->findCatalogItem($state);
                            if ($item) {
                                $set('unit_price', number_format((float) $item->unit_price, 2, '.', ''));
                            }
                        })
                        ->required(),
                    Select::make('chrgcode')
                        ->label('Charge Type')
                        ->options(CsrSalesService::CHARGE_CODE_LABELS)
                        ->default('DRUMF')
                        ->native(false)
                        ->required(),
                    TextInput::make('unit_price')
                        ->label('Price (PHP)')
                        ->numeric()
                        ->minValue(0)
                        ->step('0.01')
                        ->required(),
                    TextInput::make('cash_qty')
                        ->label('Cash (Qty)')
                        ->integer()
                        ->minValue(1)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    abort_unless((bool) auth()->user()?->canAccessCsrSalesReport(), 403);

                    $target = $this->resolveCashEntryTarget();
                    if (! $target) {
                        return;
                    }

                    $service = app(CsrSalesService::class);
                    $catalogItem = $service->findCatalogItem((string) $data['cl2comb']);

                    $service->saveCashQty([
                        'period_type' => $target['period_type'],
                        'entry_date' => $target['entry_date'],
                        'cl2comb' => $data['cl2comb'],
                        'unit_price' => $data['unit_price'],
                        'item_description' => $catalogItem?->item_description ?? $data['cl2comb'],
                        'supplier_name' => $catalogItem?->supplier_name ?? 'CSR',
                        'chrgcode' => $data['chrgcode'],
                        'cash_qty' => $data['cash_qty'],
                    ], auth()->user());

                    $this->cachedReport = null;

                    Notification::make()
                        ->title('Cash entry saved')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function getReportData(): array
    {
        if ($this->cachedReport !== null) {
            return $this->cachedReport;
        }

        $period = $this->data['period'] ?? 'day';

        return $this->cachedReport = app(CsrSalesService::class)->periodSummary($period, $this->data ?? []);
    }

    public function saveRowCashQty(string $rowKey, mixed $value): void
    {
        abort_unless((bool) auth()->user()?->canAccessCsrSalesReport(), 403);

        $target = $this->resolveCashEntryTarget();
        if (! $target) {
            return;
        }

        $row = $this->getReportData()['rows']->firstWhere('row_key', $rowKey);
        if (! $row) {
            return;
        }

        $cashQty = max(0, (int) $value);

        app(CsrSalesService::class)->saveCashQty([
            'period_type' => $target['period_type'],
            'entry_date' => $target['entry_date'],
            'cl2comb' => $row->cl2comb,
            'unit_price' => $row->unit_price,
            'item_description' => $row->item_description,
            'supplier_name' => $row->supplier_name,
            'chrgcode' => $row->chrgcode,
            'cash_qty' => $cashQty,
        ], auth()->user());

        $this->cachedReport = null;

        Notification::make()
            ->title("Updated Cash Qty for {$row->item_description}")
            ->success()
            ->send();
    }

    public function getPeriodLabel(): string
    {
        $period = $this->data['period'] ?? 'day';
        if ($period === 'day') {
            $label = Carbon::parse($this->data['date'] ?? now()->toDateString())->format('M d, Y');
            $from = trim((string) ($this->data['time_from'] ?? ''));
            $to = trim((string) ($this->data['time_to'] ?? ''));

            if ($from !== '' || $to !== '') {
                $fromText = $from !== '' ? Carbon::parse($from)->format('H:i') : '00:00';
                $toText = $to !== '' ? Carbon::parse($to)->format('H:i') : '23:59';

                return "{$label} ({$fromText} - {$toText})";
            }

            return $label;
        }
        if ($period === 'month') {
            $year = (int) ($this->data['year'] ?? now()->year);
            $month = (int) ($this->data['month'] ?? now()->month);

            return Carbon::createFromDate($year, $month, 1)->format('F Y');
        }

        return (string) ($this->data['year'] ?? now()->year);
    }

    /**
     * @return array{period_type: string, entry_date: string}|null
     */
    private function resolveCashEntryTarget(): ?array
    {
        $period = $this->data['period'] ?? 'day';

        if ($period === 'day') {
            return [
                'period_type' => 'day',
                'entry_date' => Carbon::parse((string) ($this->data['date'] ?? now()->toDateString()))->toDateString(),
            ];
        }

        if ($period === 'month') {
            $year = (int) ($this->data['year'] ?? now()->year);
            $month = (int) ($this->data['month'] ?? now()->month);

            return [
                'period_type' => 'month',
                'entry_date' => Carbon::createFromDate($year, $month, 1)->toDateString(),
            ];
        }

        return null;
    }

    public function exportPdf(): StreamedResponse
    {
        abort_unless((bool) auth()->user()?->canAccessCsrSalesReport(), 403);

        $summary = $this->getReportData();
        $periodLabel = $this->getPeriodLabel();
        $slug = Str::slug($periodLabel);
        $filename = "rmph-csr-sales-{$slug}.pdf";

        $filters = ['Period: '.$periodLabel];
        if (! empty($this->data['chrgcode'])) {
            $filters[] = 'Charge Type: '.$this->data['chrgcode'];
        }
        if (! empty($this->data['supplier'])) {
            $filters[] = 'Supplier: '.$this->data['supplier'];
        }
        if (! empty($this->data['search'])) {
            $filters[] = 'Search: '.$this->data['search'];
        }

        $pdf = Pdf::loadView('reports.csr_sales', [
            'title' => 'Central Supply (CSR) Sales & Charge Slips Report',
            'rows' => $summary['rows'],
            'totals' => $summary['totals'],
            'filterSummary' => implode(' | ', $filters),
            'generatedAt' => now()->format('M d, Y h:i A'),
            'preparedBy' => auth()->user()?->name ?? 'Central Supply',
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
}
