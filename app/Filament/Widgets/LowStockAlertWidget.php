<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Items\ItemResource;
use App\Models\Item;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LowStockAlertWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->is_active && ! auth()->user()?->isWard();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Low & Out-of-Stock')
            ->emptyStateHeading('Stock levels healthy')
            ->emptyStateDescription('No active items at or below reorder point.')
            ->query(
                Item::query()
                    ->where('is_active', true)
                    ->withCurrentStock()
                    ->lowStock()
                    ->orderBy('stock_batches_sum_quantity_remaining')
            )
            ->recordUrl(fn (Item $record): ?string => ItemResource::canEdit($record)
                ? ItemResource::getUrl('edit', ['record' => $record])
                : null)
            ->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('stock_no')->label('Stock #')->placeholder('-'),
                TextColumn::make('description')->label('Item')->weight('semibold')->wrap()->extraAttributes(['class' => 'min-w-48']),
                TextColumn::make('category')->badge(),
                TextColumn::make('unit'),
                TextColumn::make('stock_batches_sum_quantity_remaining')
                    ->label('On Hand')
                    ->numeric()
                    ->default(0)
                    ->alignEnd(),
                TextColumn::make('reorder_point')
                    ->label('Reorder')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label('Status')
                    ->getStateUsing(fn (Item $record): string => $record->current_stock === 0 ? 'Out' : 'Low')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Out' ? 'danger' : 'warning'),
            ])
            ->recordActions([
                Action::make('stock_card')
                    ->label('Card')
                    ->icon(Heroicon::OutlinedDocumentChartBar)
                    ->color('gray')
                    ->url(fn (Item $record): string => route('reports.export', [
                        'type' => 'stock_card',
                        'format' => 'pdf',
                        'item_id' => $record->id,
                    ]))
                    ->openUrlInNewTab(),
            ]);
    }
}
