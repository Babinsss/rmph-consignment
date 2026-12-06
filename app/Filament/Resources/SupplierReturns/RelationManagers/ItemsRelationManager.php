<?php

namespace App\Filament\Resources\SupplierReturns\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Returned Batches';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('item.description')->label('Item')->weight('semibold'),
                TextColumn::make('stockBatch.batch_number')->label('Lot #'),
                TextColumn::make('stockBatch.expiry_date')->label('Expiry')->date('M d, Y')->placeholder('-'),
                TextColumn::make('quantity')->label('Qty')->numeric()->alignEnd(),
                TextColumn::make('unit_cost')->label('Cost')->money('PHP')->alignEnd(),
                TextColumn::make('total_cost')->label('Total')->money('PHP')->alignEnd(),
            ]);
    }
}
