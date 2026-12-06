<?php

namespace App\Filament\Resources\Items\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StockBatchesRelationManager extends RelationManager
{
    protected static string $relationship = 'stockBatches';

    protected static ?string $title = 'Batches (FEFO)';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->fefo())
            ->columns([
                TextColumn::make('batch_number')->label('Lot #')->searchable(),
                TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                TextColumn::make('expiry_date')->label('Expiry')->date('M d, Y')->placeholder('-'),
                TextColumn::make('unit_cost')->label('Cost')->money('PHP')->alignEnd(),
                TextColumn::make('quantity_received')->label('Received')->numeric()->alignEnd(),
                TextColumn::make('quantity_remaining')->label('Remaining')->numeric()->alignEnd()->badge()->color(fn (int $state): string => $state > 0 ? 'success' : 'gray'),
                TextColumn::make('received_date')->label('Date')->date('M d, Y'),
            ]);
    }
}
