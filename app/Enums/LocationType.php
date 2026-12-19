<?php

namespace App\Enums;

enum LocationType: string
{
    case Branch = 'branch';
    case Office = 'office';
    case Clinic = 'clinic';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Branch => 'Cabang',
            self::Office => 'Kantor',
            self::Clinic => 'Klinik',
            self::Other => 'Lainnya',
        };
    }
}
