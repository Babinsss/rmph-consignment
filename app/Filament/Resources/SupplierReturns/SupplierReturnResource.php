<?php

namespace App\Filament\Resources\SupplierReturns;

use App\Enums\ReturnReason;
use App\Filament\Resources\SupplierReturns\Pages\CreateSupplierReturn;
use App\Filament\Resources\SupplierReturns\Pages\ListSupplierReturns;
use App\Filament\Resources\SupplierReturns\Pages\ViewSupplierReturn;
use App\Filament\Resources\SupplierReturns\RelationManagers\ItemsRelationManager;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierReturn;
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
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

class SupplierReturnResource extends Resource
{
    protected static ?string $model = SupplierReturn::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Transactions';

    protected static ?string $navigationLabel = 'Returns';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'reference_no';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['supplier', 'returnedBy'])->withSum('items', 'quantity');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Return Details')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('reference_no')
                            ->label('Return #')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(80)
                            ->default(fn (): string => 'RET-'.now()->format('Ymd-His')),
                        Select::make('supplier_id')
                            ->label('Supplier')
                            ->options(fn () => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('lines', [['stock_batch_id' => null, 'quantity' => null]]))
                            ->required(),
                        DatePicker::make('return_date')
                            ->label('Date')
                            ->default(now())
                            ->required(),
                        Select::make('reason')
                            ->label('Reason')
                            ->options(ReturnReason::class)
                            ->default(ReturnReason::NearExpiry->value)
                            ->required(),
                        Textarea::make('notes')
                            ->label('Notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Returned Batches')
                    ->columnSpanFull()
                    ->visibleOn('create')
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->columns(['default' => 1, 'md' => 4])
                            ->live(onBlur: true)
                            ->schema([
                                Select::make('stock_batch_id')
                                    ->label('Batch')
                                    ->options(function (Get $get): array {
                                        $supplierId = $get('../../supplier_id');
                                        if (! $supplierId) {
                                            return [];
                                        }

                                        return StockBatch::query()
                                            ->with(['item', 'supplier'])
                                            ->where('supplier_id', $supplierId)
                                            ->available()
                                            ->fefo()
                                            ->get()
                                            ->mapWithKeys(fn (StockBatch $b): array => [
                                                $b->id => "{$b->item->description} | {$b->option_label}",
                                            ])
                                            ->toArray();
                                    })
                                    ->searchable()
                                    ->live()
                                    ->required()
                                    ->columnSpan(['md' => 3]),
                                TextInput::make('quantity')
                                    ->label('Qty')
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue(fn (Get $get): ?int => self::batchRemaining($get))
                                    ->helperText(fn (Get $get): ?string => ($avail = self::batchRemaining($get)) !== null
                                        ? "Avail: {$avail}"
                                        : null)
                                    ->live(onBlur: true)
                                    ->required()
                                    ->columnSpan(['md' => 1]),
                            ]),
                        TextEntry::make('return_summary')
                            ->hiddenLabel()
                            ->html()
                            ->state(function (Get $get): HtmlString {
                                $lines = collect($get('lines') ?? []);
                                $units = $lines->sum(fn ($l): int => max(0, (int) ($l['quantity'] ?? 0)));

                                $batchIds = $lines->pluck('stock_batch_id')->filter()->unique()->all();
                                $costs = empty($batchIds)
                                    ? collect()
                                    : StockBatch::query()->whereIn('id', $batchIds)->pluck('unit_cost', 'id');

                                $totalCost = $lines->sum(function ($l) use ($costs): float {
                                    $qty = max(0, (int) ($l['quantity'] ?? 0));
                                    $cost = (float) ($costs[$l['stock_batch_id'] ?? 0] ?? 0);

                                    return $qty * $cost;
                                });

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
            ->defaultSort('return_date', 'desc')
            ->columns([
                TextColumn::make('reference_no')
                    ->label('Return #')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),
                TextColumn::make('return_date')
                    ->label('Date')
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('supplier.name')
                    ->label('Supplier')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Reason')
                    ->badge(),
                TextColumn::make('items_sum_quantity')
                    ->label('Units')
                    ->numeric()
                    ->default(0)
                    ->alignEnd(),
                TextColumn::make('returnedBy.name')
                    ->label('Processed By')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')->searchable(),
                SelectFilter::make('reason')->label('Reason')->options(ReturnReason::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplierReturns::route('/'),
            'create' => CreateSupplierReturn::route('/create'),
            'view' => ViewSupplierReturn::route('/{record}'),
        ];
    }

    private static function batchRemaining(Get $get): ?int
    {
        $batchId = $get('stock_batch_id');

        return $batchId
            ? (int) StockBatch::query()->whereKey($batchId)->value('quantity_remaining')
            : null;
    }
}
