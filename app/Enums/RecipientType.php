<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RecipientType: string implements HasColor, HasLabel
{
    case Ward = 'ward';
    case Patient = 'patient';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ward => 'Ward / Department',
            self::Patient => 'Patient',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Ward => 'primary',
            self::Patient => 'warning',
        };
    }
}
