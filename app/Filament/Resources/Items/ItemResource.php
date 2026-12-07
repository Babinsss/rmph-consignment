<?php

namespace App\Filament\Resources\Items;

use App\Enums\ItemCategory;
use App\Filament\Resources\Items\Pages\CreateItem;
use App\Filament\Resources\Items\Pages\EditItem;
use App\Filament\Resources\Items\Pages\ListItems;
use App\Filament\Resources\Items\RelationManagers\StockBatchesRelationManager;
use App\Filament\Resources\Items\RelationManagers\StockMovementsRelationManager;
use App\Models\Item;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ItemResource extends Resource
{
    protected static ?string $model = Item::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Catalog';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'description';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCurrentStock();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Item')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('stock_no')
                            ->label('Stock #')
                            ->default(fn (Get $get): string => Item::generateNextStockNo($get('category') ?? ItemCategory::MedicalSupply))
                            ->unique(ignoreRecord: true)
                            ->maxLength(60)
                            ->helperText('Auto-assigned sequentially; leave blank to auto-generate.'),
                        Select::make('category')
                            ->label('Category')
                            ->options(ItemCategory::class)
                            ->default(ItemCategory::MedicalSupply)
                            ->live()
                            ->afterStateUpdated(function (?string $operation, mixed $state, Get $get, Set $set): void {
                                if ($operation !== 'create') {
                                    return;
                                }

                                $prefixes = implode('|', array_map(
                                    fn (ItemCategory $category): string => preg_quote($category->stockPrefix(), '/'),
                                    ItemCategory::cases()
                                ));
                                $current = trim((string) ($get('stock_no') ?? ''));

                                if ($current === '' || preg_match("/^(?:{$prefixes})-\\d+$/i", $current) === 1) {
                                    $set('stock_no', Item::generateNextStockNo($state));
                                }
                            })
                            ->required(),
                        TextInput::make('description')
                            ->label('Description')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('unit')
                            ->label('Unit')
                            ->required()
                            ->default('PIECE')
                            ->maxLength(40),
                        TextInput::make('location')
                            ->label('Location')
                            ->default('Consignment Section')
                            ->maxLength(100),
                        TextInput::make('reorder_point')
                            ->label('Reorder Point')
                            ->numeric()
                            ->minValue(0)
                            ->default(20)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true),
                        Textarea::make('notes')
                            ->label('Notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('description')
            ->columns([
                TextColumn::make('stock_no')
                    ->label('Stock #')
                    ->placeholder('-')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Item')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->wrap(),
                TextColumn::make('category')
                    ->label('Category')
                    ->badge()
                    ->sortable(),
                TextColumn::make('unit')
                    ->label('Unit')
                    ->sortable(),
                TextColumn::make('stock_batches_sum_quantity_remaining')
                    ->label('On Hand')
                    ->numeric()
                    ->default(0)
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('reorder_point')
                    ->label('Reorder')
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('stock_status')
                    ->label('Status')
                    ->getStateUsing(fn (Item $record): string => match (true) {
                        $record->current_stock === 0 => 'Out',
                        $record->isLowStock() => 'Low',
                        default => 'In Stock',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Out' => 'danger',
                        'Low' => 'warning',
                        default => 'success',
                    }),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')->label('Category')->options(ItemCategory::class),
                Filter::make('low_stock')
                    ->label('Low / Out')
                    ->query(fn (Builder $query): Builder => $query->lowStock()),
                Filter::make('in_stock_only')
                    ->label('In Stock')
                    ->query(fn (Builder $query): Builder => $query->whereRaw('(SELECT COALESCE(SUM(sb.quantity_remaining), 0) FROM stock_batches sb WHERE sb.item_id = items.id) > 0')),
            ])
            ->recordActions([
                Action::make('stock_card_pdf')
                    ->label('Stock Card')
                    ->icon(Heroicon::OutlinedDocumentChartBar)
                    ->color('gray')
                    ->url(fn (Item $record): string => route('reports.export', [
                        'type' => 'stock_card',
                        'format' => 'pdf',
                        'item_id' => $record->id,
                    ]))
                    ->openUrlInNewTab(),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            StockBatchesRelationManager::class,
            StockMovementsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListItems::route('/'),
            'create' => CreateItem::route('/create'),
            'edit' => EditItem::route('/{record}/edit'),
        ];
    }
}
