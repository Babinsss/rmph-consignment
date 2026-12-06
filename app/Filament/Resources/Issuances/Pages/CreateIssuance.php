<?php

namespace App\Filament\Resources\Issuances\Pages;

use App\Filament\Resources\Issuances\IssuanceResource;
use App\Services\InventoryService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateIssuance extends CreateRecord
{
    protected static string $resource = IssuanceResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(InventoryService::class)->recordIssuance(
                [
                    'reference_no' => $data['reference_no'],
                    'issuance_date' => $data['issuance_date'],
                    'recipient_type' => $data['recipient_type'],
                    'ward_id' => $data['ward_id'] ?? null,
                    'patient_name' => $data['patient_name'] ?? null,
                    'patient_hospital_no' => $data['patient_hospital_no'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ],
                $data['lines'] ?? [],
                auth()->id()
            );
        } catch (\Throwable $e) {
            Notification::make()
                ->danger()
                ->title('Could not record issuance')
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
