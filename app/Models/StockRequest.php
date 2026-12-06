<?php

namespace App\Models;

use App\Enums\StockRequestStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference_no',
        'ward_id',
        'requested_by',
        'request_date',
        'status',
        'issuance_id',
        'processed_by',
        'processed_at',
        'notes',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'request_date' => 'date',
            'status' => StockRequestStatus::class,
            'processed_at' => 'datetime',
        ];
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function issuance(): BelongsTo
    {
        return $this->belongsTo(Issuance::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockRequestItem::class);
    }

    public function isPending(): bool
    {
        return $this->status === StockRequestStatus::Pending;
    }

    public function getTotalRequestedAttribute(): int
    {
        if (array_key_exists('items_sum_quantity_requested', $this->attributes)) {
            return (int) ($this->attributes['items_sum_quantity_requested'] ?? 0);
        }

        return (int) $this->items()->sum('quantity_requested');
    }

    public function getTotalIssuedAttribute(): int
    {
        if (array_key_exists('items_sum_quantity_issued', $this->attributes)) {
            return (int) ($this->attributes['items_sum_quantity_issued'] ?? 0);
        }

        return (int) $this->items()->sum('quantity_issued');
    }
}
