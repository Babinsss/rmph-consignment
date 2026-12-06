<?php

namespace App\Filament\Resources\StockRequests\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Items';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('item.stock_no')->label('Stock #')->placeholder('-'),
                TextColumn::make('item.description')->label('Item')->weight('semibold'),
                TextColumn::make('item.unit')->label('Unit'),
                TextColumn::make('quantity_requested')->label('Requested')->numeric()->alignEnd(),
                TextColumn::make('quantity_issued')->label('Issued')->numeric()->alignEnd(),
                TextColumn::make('notes')->label('Note')->placeholder('-'),
            ]);
    }
}
