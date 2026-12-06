<?php

namespace App\Filament\Resources\StockMovements;

use App\Enums\MovementType;
use App\Filament\Resources\Deliveries\DeliveryResource;
use App\Filament\Resources\Issuances\IssuanceResource;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use App\Models\Delivery;
use App\Models\Issuance;
use App\Models\StockMovement;
use App\Models\SupplierReturn;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock Ledger';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['item', 'stockBatch', 'supplier', 'user']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('movement_date')
                    ->label('Date')
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('item.description')
                    ->label('Item')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->wrap(),
                TextColumn::make('reference_no')
                    ->label('Ref #')
                    ->searchable()
                    ->color('primary')
                    ->url(fn (StockMovement $record): ?string => match ($record->reference_type) {
                        Delivery::class => DeliveryResource::getUrl('view', ['record' => $record->reference_id]),
                        Issuance::class => IssuanceResource::getUrl('view', ['record' => $record->reference_id]),
                        SupplierReturn::class => SupplierReturnResource::getUrl('view', ['record' => $record->reference_id]),
                        default => null,
                    }),
                TextColumn::make('movement_type')
                    ->label('Type')
                    ->badge(),
                TextColumn::make('party_name')
                    ->label('Party')
                    ->searchable(),
                TextColumn::make('stockBatch.batch_number')
                    ->label('Lot #')
                    ->toggleable(),
                TextColumn::make('quantity_in')
                    ->label('In')
                    ->numeric()
                    ->color('success')
                    ->alignEnd(),
                TextColumn::make('quantity_out')
                    ->label('Out')
                    ->numeric()
                    ->color('info')
                    ->alignEnd(),
                TextColumn::make('unit_cost')
                    ->label('Cost')
                    ->money('PHP')
                    ->alignEnd(),
                TextColumn::make('balance_after')
                    ->label('Balance')
                    ->numeric()
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('remarks')
                    ->label('Remarks')
                    ->limit(32)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('item_id')
                    ->label('Item')
                    ->relationship('item', 'description')
                    ->searchable(),
                SelectFilter::make('movement_type')
                    ->label('Type')
                    ->options(MovementType::class),
                SelectFilter::make('supplier_id')
                    ->label('Supplier')
                    ->relationship('supplier', 'name')
                    ->searchable(),
                Filter::make('movement_date')
                    ->form([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('until')->label('To'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'], fn (Builder $q, $date) => $q->whereDate('movement_date', '>=', $date))
                            ->when($data['until'], fn (Builder $q, $date) => $q->whereDate('movement_date', '<=', $date));
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockMovements::route('/'),
        ];
    }
}
