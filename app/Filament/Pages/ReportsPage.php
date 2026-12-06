<?php

namespace App\Filament\Pages;

use App\Enums\ItemCategory;
use App\Enums\RecipientType;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\Ward;
use App\Services\ReportService;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ReportsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Reports';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->is_active && ! $user->isWard();
    }

    protected string $view = 'filament.pages.reports-page';

    public ?array $data = [
        'type' => 'stock_on_hand',
        'category' => null,
        'supplier_id' => null,
        'ward_id' => null,
        'recipient_type' => null,
        'item_id' => null,
        'date_from' => null,
        'date_to' => null,
        'days' => 90,
        'low_stock_only' => false,
    ];

    public function mount(): void
    {
        $this->form->fill($this->data);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Filters')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('type')
                            ->label('Report')
                            ->options([
                                'stock_on_hand' => 'Stock on Hand',
                                'deliveries' => 'Delivery History',
                                'utilization' => 'Utilization',
                                'near_expiry' => 'Near-Expiry',
                                'stock_card' => 'Stock Card (GF-18)',
                            ])
                            ->default('stock_on_hand')
                            ->native(false)
                            ->live()
                            ->required(),
                        Select::make('category')
                            ->label('Category')
                            ->placeholder('All')
                            ->options(ItemCategory::class)
                            ->native(false)
                            ->live()
                            ->visible(fn (Get $get): bool => $get('type') !== 'stock_card'),
                        Select::make('item_id')
                            ->label('Item')
                            ->options(fn () => Item::query()->orderBy('description')->pluck('description', 'id'))
                            ->searchable()
                            ->live()
                            ->visible(fn (Get $get): bool => $get('type') === 'stock_card'),
                        Select::make('supplier_id')
                            ->label('Supplier')
                            ->placeholder('All')
                            ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->live()
                            ->visible(fn (Get $get): bool => in_array($get('type'), ['deliveries', 'near_expiry'], true)),
                        Select::make('recipient_type')
                            ->label('Recipient')
                            ->placeholder('All')
                            ->options(RecipientType::class)
                            ->native(false)
                            ->live()
                            ->visible(fn (Get $get): bool => $get('type') === 'utilization'),
                        Select::make('ward_id')
                            ->label('Ward')
                            ->placeholder('All')
                            ->options(fn () => Ward::query()->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->live()
                            ->visible(fn (Get $get): bool => $get('type') === 'utilization'),
                        DatePicker::make('date_from')
                            ->label('From')
                            ->live()
                            ->visible(fn (Get $get): bool => in_array($get('type'), ['deliveries', 'utilization', 'stock_card'], true)),
                        DatePicker::make('date_to')
                            ->label('To')
                            ->live()
                            ->visible(fn (Get $get): bool => in_array($get('type'), ['deliveries', 'utilization', 'stock_card'], true)),
                        Select::make('days')
                            ->label('Window')
                            ->options([
                                30 => '30 days / Expired',
                                60 => '60 days / Expired',
                                90 => '90 days / Expired',
                                180 => '180 days / Expired',
                                365 => '365 days / Expired',
                            ])
                            ->default(90)
                            ->native(false)
                            ->live()
                            ->visible(fn (Get $get): bool => $get('type') === 'near_expiry'),
                        Toggle::make('low_stock_only')
                            ->label('Low / Out Only')
                            ->extraFieldWrapperAttributes(['class' => 'lg:pt-7'])
                            ->live()
                            ->visible(fn (Get $get): bool => $get('type') === 'stock_on_hand'),
                    ]),
            ]);
    }

    public function getExportUrl(string $format): string
    {
        $params = array_filter([
            'type' => $this->data['type'] ?? 'stock_on_hand',
            'format' => $format,
            'category' => $this->data['category'] ?? null,
            'supplier_id' => $this->data['supplier_id'] ?? null,
            'ward_id' => $this->data['ward_id'] ?? null,
            'recipient_type' => $this->data['recipient_type'] ?? null,
            'item_id' => $this->data['item_id'] ?? null,
            'date_from' => $this->data['date_from'] ?? null,
            'date_to' => $this->data['date_to'] ?? null,
            'days' => ($this->data['type'] ?? '') === 'near_expiry' ? ($this->data['days'] ?? 90) : null,
            'low_stock_only' => ! empty($this->data['low_stock_only']) ? 1 : null,
        ], fn ($v): bool => $v !== null && $v !== '');

        return route('reports.export', $params);
    }

    public function hasInvalidDateRange(): bool
    {
        $from = $this->data['date_from'] ?? null;
        $to = $this->data['date_to'] ?? null;

        return filled($from) && filled($to) && $to < $from;
    }

    public function canExport(): bool
    {
        if ($this->hasInvalidDateRange()) {
            return false;
        }

        if (($this->data['type'] ?? '') === 'stock_card') {
            return ! empty($this->data['item_id']);
        }

        return true;
    }

    public function getPreviewData(): array
    {
        if (! $this->canExport()) {
            return ['columns' => [], 'rows' => [], 'total' => 0];
        }

        $service = app(ReportService::class);
        $filters = $this->data ?? [];
        $type = $filters['type'] ?? 'stock_on_hand';

        if ($type === 'stock_on_hand') {
            $items = $service->stockOnHand($filters);

            return [
                'columns' => ['Stock #', 'Item', 'Category', 'Unit', 'On Hand', 'Reorder', 'Value (PHP)'],
                'rows' => $items->take(20)->map(fn ($item): array => [
                    $item->stock_no ?? '-',
                    $item->description,
                    $item->category->getLabel(),
                    $item->unit,
                    number_format($item->current_stock),
                    number_format($item->reorder_point),
                    number_format($item->stock_value, 2),
                ])->all(),
                'total' => $items->count(),
            ];
        }

        if ($type === 'deliveries') {
            $deliveries = $service->deliveryHistory($filters);

            return [
                'columns' => ['Date', 'DR #', 'Supplier', 'Batches', 'Units', 'Total (PHP)'],
                'rows' => $deliveries->take(20)->map(fn ($d): array => [
                    $d->delivery_date?->format('Y-m-d') ?? '-',
                    $d->dr_number,
                    $d->supplier?->name ?? '-',
                    (string) $d->stockBatches->count(),
                    number_format($d->total_quantity),
                    number_format($d->total_cost, 2),
                ])->all(),
                'total' => $deliveries->count(),
            ];
        }

        if ($type === 'utilization') {
            $lines = $service->utilizationIssuance($filters);

            return [
                'columns' => ['Date', 'RIS #', 'Recipient', 'Item', 'Lot #', 'Qty', 'Total (PHP)'],
                'rows' => $lines->take(20)->map(fn ($l): array => [
                    $l->issuance?->issuance_date?->format('Y-m-d') ?? '-',
                    $l->issuance?->reference_no ?? '-',
                    $l->issuance?->recipient_display ?? '-',
                    $l->item?->description ?? '-',
                    $l->stockBatch?->batch_number ?? '-',
                    number_format($l->quantity),
                    number_format((float) $l->total_cost, 2),
                ])->all(),
                'total' => $lines->count(),
            ];
        }

        if ($type === 'near_expiry') {
            $batches = $service->nearExpiry($filters);

            return [
                'columns' => ['Item', 'Supplier', 'Lot #', 'Expiry', 'Status', 'Qty'],
                'rows' => $batches->take(20)->map(fn ($b): array => [
                    $b->item?->description ?? '-',
                    $b->supplier?->name ?? '-',
                    $b->batch_number,
                    $b->expiry_date?->format('Y-m-d') ?? '-',
                    $b->isExpired() ? 'Expired' : ($b->days_until_expiry.'d'),
                    number_format($b->quantity_remaining),
                ])->all(),
                'total' => $batches->count(),
            ];
        }

        $card = $service->stockCard((int) $filters['item_id'], $filters);
        $movements = $card['movements'];

        return [
            'columns' => ['Date', 'Ref #', 'Type', 'Party', 'In', 'Out', 'Balance'],
            'rows' => $movements->take(20)->map(fn ($m): array => [
                $m->movement_date?->format('Y-m-d') ?? '-',
                $m->reference_no,
                $m->movement_type->getLabel(),
                $m->party_name,
                $m->quantity_in > 0 ? number_format($m->quantity_in) : '-',
                $m->quantity_out > 0 ? number_format($m->quantity_out) : '-',
                number_format($m->balance_after),
            ])->all(),
            'total' => $movements->count(),
        ];
    }
}
