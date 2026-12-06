<?php

namespace App\Models;

use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id',
        'stock_batch_id',
        'supplier_id',
        'movement_type',
        'reference_type',
        'reference_id',
        'reference_no',
        'party_name',
        'movement_date',
        'quantity_in',
        'quantity_out',
        'unit_cost',
        'total_cost',
        'balance_after',
        'user_id',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => MovementType::class,
            'movement_date' => 'date',
            'quantity_in' => 'integer',
            'quantity_out' => 'integer',
            'unit_cost' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'balance_after' => 'integer',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
