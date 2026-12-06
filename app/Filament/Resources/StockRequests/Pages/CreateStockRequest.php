<?php

namespace App\Filament\Resources\StockRequests\Pages;

use App\Filament\Resources\StockRequests\StockRequestResource;
use App\Services\StockRequestService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStockRequest extends CreateRecord
{
    protected static string $resource = StockRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(StockRequestService::class)->createRequest(
                [
                    'reference_no' => $data['reference_no'] ?? null,
                    'ward_id' => $data['ward_id'] ?? null,
                    'request_date' => $data['request_date'] ?? now()->toDateString(),
                    'notes' => $data['notes'] ?? null,
                ],
                $data['lines'] ?? [],
                auth()->user()
            );
        } catch (\Throwable $e) {
            Notification::make()
                ->danger()
                ->title('Could not submit request')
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
