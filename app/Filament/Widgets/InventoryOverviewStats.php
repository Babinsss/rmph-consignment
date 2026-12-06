<?php

namespace App\Filament\Widgets;

use App\Enums\ItemCategory;
use App\Models\Item;
use App\Models\StockBatch;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InventoryOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->is_active && ! auth()->user()?->isWard();
    }

    protected function getStats(): array
    {
        $totalItems = Item::query()->where('is_active', true)->count();
        $medSuppliesCount = Item::query()->where('is_active', true)->where('category', ItemCategory::MedicalSupply->value)->count();
        $drugsCount = Item::query()->where('is_active', true)->where('category', ItemCategory::DrugMedicine->value)->count();

        $totalUnits = (int) StockBatch::query()->sum('quantity_remaining');
        $totalValue = (float) StockBatch::query()
            ->where('quantity_remaining', '>', 0)
            ->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as total')
            ->value('total');

        $lowStockCount = Item::query()->where('is_active', true)->lowStock()->count();
        $nearExpiryCount = StockBatch::query()->expiringWithinDays(90)->count();

        return [
            Stat::make('Catalog Items', number_format($totalItems))
                ->description("{$medSuppliesCount} Supplies · {$drugsCount} Drugs")
                ->color('primary'),
            Stat::make('Units on Hand', number_format($totalUnits))
                ->description('PHP '.number_format($totalValue, 2))
                ->color('success'),
            Stat::make('Low Stock', number_format($lowStockCount))
                ->description('At or below reorder')
                ->color($lowStockCount > 0 ? 'warning' : 'success'),
            Stat::make('Expiry Alerts', number_format($nearExpiryCount))
                ->description('90d or expired')
                ->color($nearExpiryCount > 0 ? 'danger' : 'success'),
        ];
    }
}
