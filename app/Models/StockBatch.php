<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id',
        'supplier_id',
        'delivery_id',
        'batch_number',
        'expiry_date',
        'unit_cost',
        'quantity_received',
        'quantity_remaining',
        'received_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'received_date' => 'date',
            'unit_cost' => 'decimal:2',
            'quantity_received' => 'integer',
            'quantity_remaining' => 'integer',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('quantity_remaining', '>', 0);
    }

    /**
     * Order batches by First-Expiry-First-Out (null expiry last), then oldest received date.
     */
    public function scopeFefo(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expiry_date', 'asc')
            ->orderBy('received_date', 'asc')
            ->orderBy('id', 'asc');
    }

    public function scopeExpiringWithinDays(Builder $query, int $days = 90): Builder
    {
        $cutoff = Carbon::today()->addDays($days);

        return $query->where('quantity_remaining', '>', 0)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $cutoff);
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(Carbon::today());
    }

    public function isNearExpiry(int $days = 90): bool
    {
        if ($this->expiry_date === null || $this->isExpired()) {
            return false;
        }

        return $this->expiry_date->lte(Carbon::today()->addDays($days));
    }

    public function getDaysUntilExpiryAttribute(): ?int
    {
        if ($this->expiry_date === null) {
            return null;
        }

        return (int) Carbon::today()->diffInDays($this->expiry_date, false);
    }

    public function getOptionLabelAttribute(): string
    {
        $expiry = $this->expiry_date ? $this->expiry_date->format('Y-m-d') : 'No Expiry';
        $supplierName = $this->supplier?->name ?? 'Unknown';

        return "{$this->batch_number} | {$supplierName} | Exp: {$expiry} | Qty: {$this->quantity_remaining} | Cost: " . number_format((float) $this->unit_cost, 2);
    }
}
