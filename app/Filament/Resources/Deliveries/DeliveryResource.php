<?php

namespace App\Filament\Resources\Deliveries;

use App\Filament\Resources\Deliveries\Pages\CreateDelivery;
use App\Filament\Resources\Deliveries\Pages\ListDeliveries;
use App\Filament\Resources\Deliveries\Pages\ViewDelivery;
use App\Filament\Resources\Deliveries\RelationManagers\StockBatchesRelationManager;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

class DeliveryResource extends Resource
{
    protected static ?string $model = Delivery::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|UnitEnum|null $navigationGroup = 'Transactions';

    protected static ?string $navigationLabel = 'Deliveries';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'dr_number';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['supplier', 'receiver']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Delivery Details')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('dr_number')
                            ->label('DR #')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(80)
                            ->default(fn (): string => 'DR-'.now()->format('Ymd-His')),
                        Select::make('supplier_id')
                            ->label('Supplier')
                            ->options(fn () => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                        DatePicker::make('delivery_date')
                            ->label('Date')
                            ->default(now())
                            ->required(),
                        Textarea::make('notes')
                            ->label('Notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Delivered Batches')
                    ->columnSpanFull()
                    ->visibleOn('create')
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->columns(['default' => 1, 'md' => 6])
                            ->live(onBlur: true)
                            ->schema([
                                Select::make('item_id')
                                    ->label('Item')
                                    ->options(fn () => Item::query()
                                        ->where('is_active', true)
                                        ->orderBy('description')
                                        ->get()
                                        ->mapWithKeys(fn (Item $i): array => [$i->id => "{$i->description} ({$i->unit})"]))
                                    ->searchable()
                                    ->required()
                                    ->columnSpan(['md' => 3]),
                                TextInput::make('batch_number')
                                    ->label('Lot #')
                                    ->required()
                                    ->maxLength(100)
                                    ->columnSpan(['md' => 1]),
                                DatePicker::make('expiry_date')
                                    ->label('Expiry')
                                    ->columnSpan(['md' => 2]),
                                TextInput::make('quantity')
                                    ->label('Qty')
                                    ->numeric()
                                    ->minValue(1)
                                    ->live(onBlur: true)
                                    ->required()
                                    ->columnSpan(['md' => 1]),
                                TextInput::make('unit_cost')
                                    ->label('Unit Cost')
                                    ->prefix('PHP')
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0)
                                    ->live(onBlur: true)
                                    ->required()
                                    ->columnSpan(['md' => 2]),
                                TextInput::make('notes')
                                    ->label('Line Note')
                                    ->maxLength(255)
                                    ->columnSpan(['md' => 3]),
                            ]),
                        TextEntry::make('delivery_summary')
                            ->hiddenLabel()
                            ->html()
                            ->state(function (Get $get): HtmlString {
                                $lines = collect($get('lines') ?? []);
                                $units = $lines->sum(fn ($l): int => max(0, (int) ($l['quantity'] ?? 0)));
                                $totalCost = $lines->sum(fn ($l): float => max(0, (int) ($l['quantity'] ?? 0)) * max(0, (float) ($l['unit_cost'] ?? 0)));

                                return new HtmlString(view('filament.components.transaction-summary', [
                                    'lines' => $lines->count(),
                                    'units' => $units,
                                    'totalCost' => $totalCost,
                                ])->render());
                            }),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('delivery_date', 'desc')
            ->columns([
                TextColumn::make('dr_number')
                    ->label('DR #')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),
                TextColumn::make('delivery_date')
                    ->label('Date')
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('supplier.name')
                    ->label('Supplier')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('stock_batches_count')
                    ->counts('stockBatches')
                    ->label('Lines')
                    ->alignEnd(),
                TextColumn::make('total_quantity')
                    ->label('Units')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('total_cost')
                    ->label('Total Cost')
                    ->money('PHP')
                    ->alignEnd(),
                TextColumn::make('receiver.name')
                    ->label('Received By')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('supplier_id')
                    ->label('Supplier')
                    ->relationship('supplier', 'name')
                    ->searchable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            StockBatchesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveries::route('/'),
            'create' => CreateDelivery::route('/create'),
            'view' => ViewDelivery::route('/{record}'),
        ];
    }
}
