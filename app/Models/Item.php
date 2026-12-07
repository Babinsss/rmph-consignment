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

    protected static function booted(): void
    {
        static::creating(function (self $item): void {
            if (blank($item->stock_no)) {
                $item->stock_no = static::generateNextStockNo($item->category);
            }
        });
    }

    /**
     * Generate the next sequential stock number for a category (e.g. MS-0337, DM-0001).
     */
    public static function generateNextStockNo(ItemCategory|string|null $category = null): string
    {
        $categoryEnum = match (true) {
            $category instanceof ItemCategory => $category,
            is_string($category) => ItemCategory::tryFrom($category) ?? ItemCategory::MedicalSupply,
            default => ItemCategory::MedicalSupply,
        };

        $prefix = $categoryEnum->stockPrefix();
        $pattern = '/^'.preg_quote($prefix, '/').'-(\d+)$/i';
        $max = 0;

        foreach (static::query()->where('stock_no', 'like', $prefix.'-%')->pluck('stock_no') as $existing) {
            if (preg_match($pattern, (string) $existing, $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        $next = $max + 1;
        do {
            $candidate = sprintf('%s-%04d', $prefix, $next);
            $next++;
        } while (static::query()->where('stock_no', $candidate)->exists());

        return $candidate;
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
