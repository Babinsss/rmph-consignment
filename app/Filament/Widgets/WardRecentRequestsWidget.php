<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\StockRequests\StockRequestResource;
use App\Models\StockRequest;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class WardRecentRequestsWidget extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isWard() && auth()->user()?->ward_id !== null;
    }

    public function table(Table $table): Table
    {
        $wardId = (int) auth()->user()->ward_id;

        return $table
            ->heading('Recent Requests')
            ->emptyStateHeading('No requests yet')
            ->emptyStateDescription('Submit a stock request to track daily, monthly, and yearly usage.')
            ->query(
                StockRequest::query()
                    ->where('ward_id', $wardId)
                    ->withSum('items', 'quantity_requested')
                    ->withSum('items', 'quantity_issued')
                    ->orderByDesc('id')
            )
            ->recordUrl(fn (StockRequest $record): string => StockRequestResource::getUrl('view', ['record' => $record]))
            ->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('reference_no')->label('Req #')->weight('semibold'),
                TextColumn::make('request_date')->label('Date')->date('M d, Y'),
                TextColumn::make('items_sum_quantity_requested')->label('Requested')->numeric()->default(0)->alignEnd(),
                TextColumn::make('items_sum_quantity_issued')->label('Issued')->numeric()->default(0)->alignEnd(),
                TextColumn::make('status')->label('Status')->badge(),
            ]);
    }
}
