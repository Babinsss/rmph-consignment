<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends Model
{
    use HasFactory;

    protected $fillable = [
        'dr_number',
        'supplier_id',
        'delivery_date',
        'received_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function stockBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function getTotalQuantityAttribute(): int
    {
        return (int) $this->stockBatches()->sum('quantity_received');
    }

    public function getTotalCostAttribute(): float
    {
        return (float) $this->stockBatches()
            ->selectRaw('COALESCE(SUM(quantity_received * unit_cost), 0) as total')
            ->value('total');
    }
}
