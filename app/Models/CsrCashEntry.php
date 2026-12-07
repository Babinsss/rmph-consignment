<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CsrCashEntry extends Model
{
    protected $fillable = [
        'period_type',
        'entry_date',
        'cl2comb',
        'unit_price',
        'item_description',
        'supplier_name',
        'chrgcode',
        'cash_qty',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'unit_price' => 'decimal:2',
            'cash_qty' => 'integer',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
