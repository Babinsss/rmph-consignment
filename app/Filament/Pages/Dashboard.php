<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Deliveries\DeliveryResource;
use App\Filament\Resources\Issuances\IssuanceResource;
use App\Filament\Resources\StockRequests\StockRequestResource;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'Overview';

    public function getTitle(): string|Htmlable
    {
        $user = auth()->user();
        if ($user?->isWard() && $user->ward) {
            return $user->ward->name;
        }

        return 'Overview';
    }

    protected function getHeaderActions(): array
    {
        $isWard = auth()->user()?->isWard() ?? false;

        return [
            Action::make('csr_sales_report')
                ->label('CSR Sales & Slips')
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->color('gray')
                ->url(fn (): string => CsrSalesReportPage::getUrl())
                ->visible(CsrSalesReportPage::canAccess()),
            Action::make('csr_stock_card')
                ->label('CSR Stock Card')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->color('gray')
                ->url(fn (): string => CsrStockCardPage::getUrl())
                ->visible(CsrStockCardPage::canAccess()),
            Action::make('request_tracker')
                ->label('Tracker')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->url(fn (): string => RequestTrackerPage::getUrl())
                ->visible($isWard && RequestTrackerPage::canAccess()),
            Action::make('new_request')
                ->label('New Request')
                ->icon(Heroicon::OutlinedPlus)
                ->color('primary')
                ->url(fn (): string => StockRequestResource::getUrl('create'))
                ->visible($isWard && StockRequestResource::canCreate()),
            Action::make('receive_delivery')
                ->label('Receive')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn (): string => DeliveryResource::getUrl('create'))
                ->visible(! $isWard && DeliveryResource::canCreate()),
            Action::make('issue_stock')
                ->label('Issue Stock')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('primary')
                ->url(fn (): string => IssuanceResource::getUrl('create'))
                ->visible(! $isWard && IssuanceResource::canCreate()),
        ];
    }
}
