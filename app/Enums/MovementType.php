<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MovementType: string implements HasColor, HasLabel
{
    case Receive = 'receive';
    case Issue = 'issue';
    case ReturnToSupplier = 'return_to_supplier';
    case Adjustment = 'adjustment';

    public function getLabel(): string
    {
        return match ($this) {
            self::Receive => 'Received',
            self::Issue => 'Issued / Dispensed',
            self::ReturnToSupplier => 'Returned to Supplier',
            self::Adjustment => 'Stock Adjustment',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Receive => 'success',
            self::Issue => 'info',
            self::ReturnToSupplier => 'warning',
            self::Adjustment => 'gray',
        };
    }
}
