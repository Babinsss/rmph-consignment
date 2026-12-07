<?php

namespace App\Filament\Resources\StockRequests\Pages;

use App\Filament\Resources\Issuances\IssuanceResource;
use App\Filament\Resources\StockRequests\StockRequestResource;
use App\Models\Item;
use App\Models\StockRequest;
use App\Services\StockRequestService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewStockRequest extends ViewRecord
{
    protected static string $resource = StockRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StockRequestResource::makePrintAction('print_form', 'Print Form (RMH-CON-F01)'),
            Action::make('fulfill')
                ->label('Fulfill & Issue')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('primary')
                ->visible(fn (): bool => auth()->user()?->can('fulfill', $this->record) ?? false)
                ->form(function (): array {
                    /** @var StockRequest $record */
                    $record = $this->record->loadMissing('items');
                    $stocks = Item::query()
                        ->withCurrentStock()
                        ->whereIn('id', $record->items->pluck('item_id'))
                        ->get()
                        ->keyBy('id');

                    $fields = [
                        DatePicker::make('issuance_date')
                            ->label('Issuance Date')
                            ->default(now())
                            ->required(),
                    ];

                    foreach ($record->items as $line) {
                        $item = $stocks->get($line->item_id);
                        $avail = $item?->current_stock ?? 0;
                        $defaultApprove = min($line->quantity_requested, $avail);

                        $fields[] = TextInput::make("approved.{$line->id}")
                            ->label(($item?->description ?? 'Item')." ({$item?->unit})")
                            ->numeric()
                            ->minValue(0)
                            ->maxValue($line->quantity_requested)
                            ->default($defaultApprove)
                            ->helperText("Req: {$line->quantity_requested} · Avail: {$avail}")
                            ->required();
                    }

                    $fields[] = Textarea::make('notes')
                        ->label('Notes')
                        ->rows(2);

                    return $fields;
                })
                ->action(function (array $data): void {
                    try {
                        app(StockRequestService::class)->fulfillRequest(
                            $this->record->id,
                            $data['approved'] ?? [],
                            auth()->user(),
                            $data['issuance_date'] ?? null,
                            $data['notes'] ?? null,
                        );

                        $this->refreshFormData(['status', 'issuance_id']);

                        Notification::make()
                            ->success()
                            ->title('Request fulfilled and issued (FEFO)')
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->danger()
                            ->title('Fulfillment failed')
                            ->body($e->getMessage())
                            ->send();
                    }
                }),
            Action::make('reject')
                ->label('Reject')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->visible(fn (): bool => auth()->user()?->can('reject', $this->record) ?? false)
                ->form([
                    Textarea::make('reason')
                        ->label('Reason')
                        ->required()
                        ->maxLength(500),
                ])
                ->action(function (array $data): void {
                    try {
                        app(StockRequestService::class)->rejectRequest(
                            $this->record->id,
                            $data['reason'],
                            auth()->user()
                        );

                        $this->refreshFormData(['status', 'rejection_reason']);

                        Notification::make()
                            ->success()
                            ->title('Request rejected')
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->danger()
                            ->title('Could not reject')
                            ->body($e->getMessage())
                            ->send();
                    }
                }),
            Action::make('cancel')
                ->label('Cancel')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn (): bool => auth()->user()?->can('cancel', $this->record) ?? false)
                ->action(function (): void {
                    try {
                        app(StockRequestService::class)->cancelRequest($this->record->id, auth()->user());
                        $this->refreshFormData(['status']);
                        Notification::make()->success()->title('Request cancelled')->send();
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Could not cancel')->body($e->getMessage())->send();
                    }
                }),
            Action::make('view_issuance')
                ->label('View Issuance')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->url(fn (): string => IssuanceResource::getUrl('view', ['record' => $this->record->issuance_id]))
                ->visible(fn (): bool => $this->record->issuance_id !== null && ! (auth()->user()?->isWard() ?? false)),
        ];
    }
}
