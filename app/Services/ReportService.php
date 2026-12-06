<?php

namespace App\Services;

use App\Enums\ItemCategory;
use App\Models\Delivery;
use App\Models\IssuanceItem;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class ReportService
{
    public function stockOnHand(array $filters = []): Collection
    {
        $query = Item::query()
            ->where('is_active', true)
            ->withCurrentStock()
            ->with([
                'stockBatches' => fn ($q) => $q->available()->fefo()->with('supplier'),
            ])
            ->orderBy('description');

        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (! empty($filters['low_stock_only'])) {
            $query->lowStock();
        }

        return $query->get();
    }

    public function deliveryHistory(array $filters = []): Collection
    {
        $query = Delivery::query()
            ->with(['supplier', 'receiver', 'stockBatches.item'])
            ->orderByDesc('delivery_date')
            ->orderByDesc('id');

        if (! empty($filters['date_from'])) {
            $query->whereDate('delivery_date', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('delivery_date', '<=', $filters['date_to']);
        }
        if (! empty($filters['supplier_id'])) {
            $query->where('supplier_id', $filters['supplier_id']);
        }
        if (! empty($filters['category'])) {
            $query->whereHas('stockBatches.item', fn ($q) => $q->where('category', $filters['category']));
        }

        return $query->get();
    }

    public function utilizationIssuance(array $filters = []): Collection
    {
        $query = IssuanceItem::query()
            ->with(['issuance.ward', 'issuance.issuer', 'item', 'stockBatch.supplier'])
            ->join('issuances', 'issuances.id', '=', 'issuance_items.issuance_id')
            ->select('issuance_items.*')
            ->orderByDesc('issuances.issuance_date')
            ->orderByDesc('issuance_items.id');

        if (! empty($filters['date_from'])) {
            $query->whereDate('issuances.issuance_date', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('issuances.issuance_date', '<=', $filters['date_to']);
        }
        if (! empty($filters['ward_id'])) {
            $query->where('issuances.ward_id', $filters['ward_id']);
        }
        if (! empty($filters['recipient_type'])) {
            $query->where('issuances.recipient_type', $filters['recipient_type']);
        }
        if (! empty($filters['category'])) {
            $query->whereHas('item', fn ($q) => $q->where('category', $filters['category']));
        }

        return $query->get();
    }

    public function nearExpiry(array $filters = []): Collection
    {
        $days = (int) ($filters['days'] ?? 90);
        if ($days <= 0) {
            $days = 90;
        }

        $query = StockBatch::query()
            ->with(['item', 'supplier'])
            ->expiringWithinDays($days)
            ->fefo();

        if (! empty($filters['supplier_id'])) {
            $query->where('supplier_id', $filters['supplier_id']);
        }
        if (! empty($filters['category'])) {
            $query->whereHas('item', fn ($q) => $q->where('category', $filters['category']));
        }

        return $query->get();
    }

    public function stockCard(int $itemId, array $filters = []): array
    {
        $item = Item::query()->withCurrentStock()->findOrFail($itemId);

        $movements = StockMovement::query()
            ->with(['stockBatch', 'supplier', 'user'])
            ->where('item_id', $item->id)
            ->when(! empty($filters['date_from']), fn ($q) => $q->whereDate('movement_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($q) => $q->whereDate('movement_date', '<=', $filters['date_to']))
            ->orderBy('movement_date')
            ->orderBy('id')
            ->get();

        return [
            'item' => $item,
            'movements' => $movements,
        ];
    }

    public function describeFilters(array $filters): string
    {
        $parts = [];
        if (! empty($filters['category'])) {
            $cat = ItemCategory::tryFrom($filters['category']);
            $parts[] = 'Category: ' . ($cat?->getLabel() ?? $filters['category']);
        }
        if (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
            $from = $filters['date_from'] ?: 'Start';
            $to = $filters['date_to'] ?: 'Present';
            $parts[] = "Period: {$from} to {$to}";
        }
        if (! empty($filters['days'])) {
            $parts[] = 'Window: <= ' . (int) $filters['days'] . ' days (Cutoff: ' . Carbon::today()->addDays((int) $filters['days'])->format('M d, Y') . ')';
        }
        if (! empty($filters['low_stock_only'])) {
            $parts[] = 'Low Stock / Out of Stock Only';
        }

        return ! empty($parts) ? implode(' | ', $parts) : 'All Records';
    }
}
