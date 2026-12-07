<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ItemCategory: string implements HasColor, HasLabel
{
    case MedicalSupply = 'medical_supply';
    case DrugMedicine = 'drug_medicine';

    public function getLabel(): string
    {
        return match ($this) {
            self::MedicalSupply => 'Medical Supplies',
            self::DrugMedicine => 'Drugs & Medicine',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::MedicalSupply => 'info',
            self::DrugMedicine => 'success',
        };
    }

    public function stockPrefix(): string
    {
        return match ($this) {
            self::MedicalSupply => 'MS',
            self::DrugMedicine => 'DM',
        };
    }
}
