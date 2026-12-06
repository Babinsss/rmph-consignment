<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\StockBatches\StockBatchResource;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use App\Models\StockBatch;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class NearExpiryAlertWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->is_active && ! auth()->user()?->isWard();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Expiry Watch (90d)')
            ->emptyStateHeading('No expiring batches')
            ->emptyStateDescription('No batches expire within 90 days.')
            ->query(
                StockBatch::query()
                    ->with(['item', 'supplier'])
                    ->expiringWithinDays(90)
                    ->fefo()
            )
            ->recordUrl(fn (): string => StockBatchResource::getUrl('index'))
            ->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('item.description')->label('Item')->weight('semibold')->wrap()->extraAttributes(['class' => 'min-w-48']),
                TextColumn::make('batch_number')->label('Lot #'),
                TextColumn::make('supplier.name')->label('Supplier'),
                TextColumn::make('expiry_date')->label('Expiry')->date('M d, Y'),
                TextColumn::make('quantity_remaining')->label('Qty')->numeric()->alignEnd(),
                TextColumn::make('status')
                    ->getStateUsing(fn (StockBatch $record): string => $record->isExpired()
                        ? 'Expired'
                        : $record->days_until_expiry.'d')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Expired' ? 'danger' : 'warning'),
            ])
            ->recordActions([
                Action::make('return_batch')
                    ->label('Return')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->url(fn (): string => SupplierReturnResource::getUrl('create'))
                    ->visible(fn (): bool => SupplierReturnResource::canCreate()),
            ]);
    }
}
