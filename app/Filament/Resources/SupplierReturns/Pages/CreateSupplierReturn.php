<?php

namespace App\Filament\Resources\SupplierReturns\Pages;

use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use App\Services\InventoryService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateSupplierReturn extends CreateRecord
{
    protected static string $resource = SupplierReturnResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(InventoryService::class)->recordSupplierReturn(
                [
                    'reference_no' => $data['reference_no'],
                    'supplier_id' => $data['supplier_id'],
                    'return_date' => $data['return_date'],
                    'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null,
                ],
                $data['lines'] ?? [],
                auth()->id()
            );
        } catch (\Throwable $e) {
            Notification::make()
                ->danger()
                ->title('Could not record supplier return')
                ->body($e->getMessage())
                ->send();

            $this->halt();
            throw $e;
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
