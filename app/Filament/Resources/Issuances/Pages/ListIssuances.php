<?php

namespace App\Filament\Resources\Issuances\Pages;

use App\Filament\Resources\Issuances\IssuanceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListIssuances extends ListRecords
{
    protected static string $resource = IssuanceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Issue / Dispense Stock')];
    }
}
