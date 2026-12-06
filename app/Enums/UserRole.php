<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum UserRole: string implements HasColor, HasLabel
{
    case Admin = 'admin';
    case ConsignmentOfficer = 'consignment_officer';
    case Pharmacist = 'pharmacist';
    case Ward = 'ward';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::ConsignmentOfficer => 'Consignment Officer',
            self::Pharmacist => 'Pharmacist',
            self::Ward => 'Ward / Cost Center',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Admin => 'danger',
            self::ConsignmentOfficer => 'primary',
            self::Pharmacist => 'success',
            self::Ward => 'info',
        };
    }
}
