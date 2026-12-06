<?php

namespace App\Filament\Resources\Deliveries\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StockBatchesRelationManager extends RelationManager
{
    protected static string $relationship = 'stockBatches';

    protected static ?string $title = 'Batches';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('item.description')->label('Item')->weight('semibold'),
                TextColumn::make('batch_number')->label('Lot #'),
                TextColumn::make('expiry_date')->label('Expiry')->date('M d, Y')->placeholder('-'),
                TextColumn::make('quantity_received')->label('Received')->numeric()->alignEnd(),
                TextColumn::make('quantity_remaining')->label('Remaining')->numeric()->alignEnd(),
                TextColumn::make('unit_cost')->label('Cost')->money('PHP')->alignEnd(),
            ]);
    }
}
