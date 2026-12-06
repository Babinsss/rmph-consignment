<?php

namespace App\Filament\Resources\Deliveries\Pages;

use App\Filament\Resources\Deliveries\DeliveryResource;
use App\Services\InventoryService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDelivery extends CreateRecord
{
    protected static string $resource = DeliveryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(InventoryService::class)->recordDelivery(
                [
                    'dr_number' => $data['dr_number'],
                    'supplier_id' => $data['supplier_id'],
                    'delivery_date' => $data['delivery_date'],
                    'notes' => $data['notes'] ?? null,
                ],
                $data['lines'] ?? [],
                auth()->id()
            );
        } catch (\Throwable $e) {
            Notification::make()
                ->danger()
                ->title('Could not record delivery')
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
