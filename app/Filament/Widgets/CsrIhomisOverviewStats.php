<?php

namespace App\Filament\Widgets;

use App\Services\CsrSalesService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CsrIhomisOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isCsr();
    }

    protected function getStats(): array
    {
        try {
            $stats = app(CsrSalesService::class)->overviewStats();

            return [
                Stat::make('CSR Today Sales', '₱'.number_format($stats['day']['total_sales'], 2))
                    ->description(number_format($stats['day']['charge_slips']).' slips · '.number_format($stats['day']['total_qty_dispensed']).' dispensed')
                    ->color('primary'),
                Stat::make('CSR Month Sales', '₱'.number_format($stats['month']['total_sales'], 2))
                    ->description(number_format($stats['month']['charge_slips']).' slips · '.now()->format('M Y'))
                    ->color('info'),
                Stat::make('CSR Year Sales', '₱'.number_format($stats['year']['total_sales'], 2))
                    ->description(number_format($stats['year']['charge_slips']).' slips · '.now()->format('Y'))
                    ->color('success'),
            ];
        } catch (\Throwable) {
            return [
                Stat::make('CSR iHOMIS Sales', 'Unavailable')
                    ->description('Read-only iHOMIS connection offline')
                    ->color('warning'),
            ];
        }
    }
}
