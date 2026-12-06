<?php

namespace App\Filament\Resources\StockBatches;

use App\Enums\ItemCategory;
use App\Filament\Resources\StockBatches\Pages\ListStockBatches;
use App\Models\StockBatch;
use App\Services\InventoryService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StockBatchResource extends Resource
{
    protected static ?string $model = StockBatch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Batches & Expiry';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['item', 'supplier']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('expiry_date', 'asc')
            ->columns([
                TextColumn::make('item.description')
                    ->label('Item')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->wrap(),
                TextColumn::make('item.category')
                    ->label('Category')
                    ->badge(),
                TextColumn::make('supplier.name')
                    ->label('Supplier')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('batch_number')
                    ->label('Lot #')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('expiry_date')
                    ->label('Expiry')
                    ->date('M d, Y')
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('expiry_status')
                    ->label('Status')
                    ->getStateUsing(function (StockBatch $record): string {
                        if ($record->quantity_remaining <= 0) {
                            return 'Depleted';
                        }
                        if ($record->expiry_date === null) {
                            return 'No Expiry';
                        }
                        if ($record->isExpired()) {
                            return 'Expired';
                        }
                        if ($record->isNearExpiry(90)) {
                            return $record->days_until_expiry.'d';
                        }

                        return 'Good';
                    })
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        $state === 'Expired' => 'danger',
                        str_ends_with($state, 'd') => 'warning',
                        $state === 'Good' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('unit_cost')
                    ->label('Cost')
                    ->money('PHP')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('quantity_remaining')
                    ->label('Qty')
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('received_date')
                    ->label('Received')
                    ->date('M d, Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('supplier_id')
                    ->label('Supplier')
                    ->relationship('supplier', 'name')
                    ->searchable(),
                SelectFilter::make('category')
                    ->label('Category')
                    ->options(ItemCategory::class)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'])
                        ? $query->whereHas('item', fn (Builder $q) => $q->where('category', $data['value']))
                        : $query),
                Filter::make('available')
                    ->label('In Stock')
                    ->default()
                    ->query(fn (Builder $query): Builder => $query->available()),
                Filter::make('near_expiry_90')
                    ->label('Expiring <= 90d')
                    ->query(fn (Builder $query): Builder => $query->expiringWithinDays(90)),
                Filter::make('expired')
                    ->label('Expired')
                    ->query(fn (Builder $query): Builder => $query->available()->whereNotNull('expiry_date')->whereDate('expiry_date', '<', Carbon::today())),
            ])
            ->recordActions([
                Action::make('adjust_stock')
                    ->label('Adjust')
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->color('warning')
                    ->visible(fn (): bool => auth()->user()?->isAdmin() || auth()->user()?->isConsignmentOfficer())
                    ->fillForm(fn (StockBatch $record): array => [
                        'new_quantity' => $record->quantity_remaining,
                    ])
                    ->form([
                        TextInput::make('new_quantity')
                            ->label('Physical Qty')
                            ->numeric()
                            ->minValue(0)
                            ->required(),
                        Textarea::make('reason')
                            ->label('Reason')
                            ->required()
                            ->maxLength(500)
                            ->placeholder('Count variance, breakage, or audit fix'),
                    ])
                    ->action(function (StockBatch $record, array $data): void {
                        try {
                            app(InventoryService::class)->recordAdjustment(
                                $record->id,
                                (int) $data['new_quantity'],
                                $data['reason'],
                                auth()->id()
                            );

                            Notification::make()
                                ->success()
                                ->title('Batch adjusted')
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->danger()
                                ->title('Adjustment failed')
                                ->body($e->getMessage())
                                ->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockBatches::route('/'),
        ];
    }
}
