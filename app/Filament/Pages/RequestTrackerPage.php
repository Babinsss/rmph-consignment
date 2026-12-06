<?php

namespace App\Filament\Pages;

use App\Enums\ItemCategory;
use App\Enums\StockRequestStatus;
use App\Models\Ward;
use App\Services\StockRequestService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class RequestTrackerPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Request Tracker';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Request Tracker';

    protected string $view = 'filament.pages.request-tracker-page';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user?->is_active && (! $user->isWard() || $user->ward_id !== null);
    }

    public function mount(): void
    {
        $this->data = [
            'period' => 'month',
            'date' => now()->toDateString(),
            'month' => (int) now()->month,
            'year' => (int) now()->year,
            'ward_id' => auth()->user()?->isWard() ? auth()->user()->ward_id : null,
            'category' => null,
            'status' => null,
            'search' => null,
        ];

        $this->form->fill($this->data);
    }

    public function form(Schema $schema): Schema
    {
        $isWard = auth()->user()?->isWard() ?? false;
        $years = range((int) now()->year - 5, (int) now()->year + 1);
        $yearOptions = array_combine($years, $years);
        $monthOptions = collect(range(1, 12))
            ->mapWithKeys(fn (int $m): array => [$m => Carbon::createFromDate(2026, $m, 1)->format('F')])
            ->all();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Period & Scope')
                    ->columns(['default' => 1, 'md' => 4])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('period')
                            ->label('Period')
                            ->options([
                                'day' => 'Specific Day',
                                'month' => 'Specific Month',
                                'year' => 'Specific Year',
                            ])
                            ->default('month')
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->required(),
                        DatePicker::make('date')
                            ->label('Date')
                            ->default(now())
                            ->live()
                            ->visible(fn (Get $get): bool => ($get('period') ?? 'month') === 'day'),
                        Select::make('month')
                            ->label('Month')
                            ->options($monthOptions)
                            ->default((int) now()->month)
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->visible(fn (Get $get): bool => ($get('period') ?? 'month') === 'month'),
                        Select::make('year')
                            ->label('Year')
                            ->options($yearOptions)
                            ->default((int) now()->year)
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->visible(fn (Get $get): bool => in_array($get('period') ?? 'month', ['month', 'year'], true)),
                        Select::make('ward_id')
                            ->label('Ward')
                            ->placeholder('All Wards')
                            ->options(fn () => Ward::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->live()
                            ->hidden($isWard),
                        Select::make('category')
                            ->label('Category')
                            ->placeholder('All')
                            ->options(ItemCategory::class)
                            ->native(false)
                            ->live(),
                        Select::make('status')
                            ->label('Status')
                            ->placeholder('All (excl. Cancelled)')
                            ->options([
                                StockRequestStatus::Pending->value => 'Pending',
                                StockRequestStatus::Fulfilled->value => 'Fulfilled',
                                StockRequestStatus::PartiallyFulfilled->value => 'Partial',
                                StockRequestStatus::Rejected->value => 'Rejected',
                            ])
                            ->native(false)
                            ->live(),
                        TextInput::make('search')
                            ->label('Item')
                            ->placeholder('Stock # or description')
                            ->live(onBlur: true),
                    ]),
            ]);
    }

    public function getTrackerData(): array
    {
        $user = auth()->user();
        $wardId = $user?->isWard()
            ? $user->ward_id
            : (! empty($this->data['ward_id']) ? (int) $this->data['ward_id'] : null);

        $period = $this->data['period'] ?? 'month';

        return app(StockRequestService::class)->wardPeriodSummary($wardId, $period, $this->data ?? []);
    }

    public function getPeriodLabel(): string
    {
        $period = $this->data['period'] ?? 'month';
        if ($period === 'day') {
            return Carbon::parse($this->data['date'] ?? now()->toDateString())->format('M d, Y');
        }
        if ($period === 'month') {
            $year = (int) ($this->data['year'] ?? now()->year);
            $month = (int) ($this->data['month'] ?? now()->month);

            return Carbon::createFromDate($year, $month, 1)->format('F Y');
        }

        return (string) ($this->data['year'] ?? now()->year);
    }

    public function exportCsv(): StreamedResponse
    {
        $summary = $this->getTrackerData();
        $periodLabel = str_replace(' ', '-', strtolower($this->getPeriodLabel()));
        $filename = "ward-request-tracker-{$periodLabel}.csv";

        return response()->streamDownload(function () use ($summary): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Stock #', 'Item', 'Category', 'Unit', 'Requests', 'Requested Qty', 'Issued Qty', 'Pending Qty']);

            foreach ($summary['rows'] as $row) {
                $cat = ItemCategory::tryFrom((string) $row->category)?->getLabel() ?? (string) $row->category;
                fputcsv($handle, [
                    $row->stock_no ?? '-',
                    $row->description,
                    $cat,
                    $row->unit,
                    (int) $row->request_count,
                    (int) $row->requested_qty,
                    (int) $row->issued_qty,
                    (int) $row->pending_qty,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
