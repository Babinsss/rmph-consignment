<?php

namespace App\Models;

use App\Enums\ItemCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_no',
        'description',
        'category',
        'unit',
        'location',
        'reorder_point',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'category' => ItemCategory::class,
            'reorder_point' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function stockBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function getCurrentStockAttribute(): int
    {
        if (array_key_exists('stock_batches_sum_quantity_remaining', $this->attributes)) {
            return (int) ($this->attributes['stock_batches_sum_quantity_remaining'] ?? 0);
        }

        return (int) $this->stockBatches()->sum('quantity_remaining');
    }

    public function getStockValueAttribute(): float
    {
        return (float) $this->stockBatches()
            ->where('quantity_remaining', '>', 0)
            ->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as total')
            ->value('total');
    }

    public function isLowStock(): bool
    {
        return $this->current_stock <= $this->reorder_point;
    }

    public function scopeWithCurrentStock(Builder $query): Builder
    {
        return $query->withSum('stockBatches', 'quantity_remaining');
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereRaw(
            '(SELECT COALESCE(SUM(sb.quantity_remaining), 0) FROM stock_batches sb WHERE sb.item_id = items.id) <= items.reorder_point'
        );
    }
}
