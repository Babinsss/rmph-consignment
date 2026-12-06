<?php

namespace App\Filament\Widgets;

use App\Enums\StockRequestStatus;
use App\Models\StockRequest;
use App\Services\StockRequestService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class WardOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isWard() && auth()->user()?->ward_id !== null;
    }

    protected function getStats(): array
    {
        $wardId = (int) auth()->user()->ward_id;
        $service = app(StockRequestService::class);

        $day = $service->wardPeriodSummary($wardId, 'day')['totals'];
        $month = $service->wardPeriodSummary($wardId, 'month')['totals'];
        $year = $service->wardPeriodSummary($wardId, 'year')['totals'];
        $pendingRequests = StockRequest::query()
            ->where('ward_id', $wardId)
            ->where('status', StockRequestStatus::Pending->value)
            ->count();

        return [
            Stat::make('Today Requested', number_format($day['requested_qty']))
                ->description(number_format($day['issued_qty']).' issued · '.now()->format('M d'))
                ->color('primary'),
            Stat::make('Month Requested', number_format($month['requested_qty']))
                ->description(number_format($month['issued_qty']).' issued · '.now()->format('M Y'))
                ->color('info'),
            Stat::make('Year Requested', number_format($year['requested_qty']))
                ->description(number_format($year['issued_qty']).' issued · '.now()->format('Y'))
                ->color('success'),
            Stat::make('Pending Requests', number_format($pendingRequests))
                ->description('Awaiting pharmacy')
                ->color($pendingRequests > 0 ? 'warning' : 'success'),
        ];
    }
}
