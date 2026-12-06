<?php

namespace App\Models;

use App\Enums\RecipientType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Issuance extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference_no',
        'issuance_date',
        'recipient_type',
        'ward_id',
        'patient_name',
        'patient_hospital_no',
        'issued_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'issuance_date' => 'date',
            'recipient_type' => RecipientType::class,
        ];
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(IssuanceItem::class);
    }

    public function getRecipientDisplayAttribute(): string
    {
        if ($this->recipient_type === RecipientType::Patient) {
            return trim($this->patient_name . ($this->patient_hospital_no ? " ({$this->patient_hospital_no})" : ''));
        }

        return $this->ward?->name ?? 'Unassigned Ward';
    }
}
