<?php

namespace App\Filament\Resources\Items\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StockMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Stock Card (GF-18)';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('movement_date')->label('Date')->date('M d, Y')->sortable(),
                TextColumn::make('reference_no')->label('Ref #')->searchable(),
                TextColumn::make('movement_type')->label('Type')->badge(),
                TextColumn::make('party_name')->label('Party')->searchable(),
                TextColumn::make('quantity_in')->label('In')->numeric()->alignEnd(),
                TextColumn::make('quantity_out')->label('Out')->numeric()->alignEnd(),
                TextColumn::make('unit_cost')->label('Cost')->money('PHP')->alignEnd(),
                TextColumn::make('balance_after')->label('Balance')->numeric()->weight('bold')->alignEnd(),
                TextColumn::make('remarks')->label('Remarks')->limit(36),
            ]);
    }
}
