<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReturnReason: string implements HasColor, HasLabel
{
    case NearExpiry = 'near_expiry';
    case Expired = 'expired';
    case Damaged = 'damaged';
    case Overstock = 'overstock';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::NearExpiry => 'Near-Expiry',
            self::Expired => 'Expired',
            self::Damaged => 'Damaged / Defective',
            self::Overstock => 'Overstock / Pull-Out',
            self::Other => 'Other',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::NearExpiry => 'warning',
            self::Expired => 'danger',
            self::Damaged => 'danger',
            self::Overstock => 'info',
            self::Other => 'gray',
        };
    }
}
