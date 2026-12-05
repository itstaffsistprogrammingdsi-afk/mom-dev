<?php

namespace App\Enums;

enum ActionItemPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Rendah',
            self::Medium => 'Sedang',
            self::Urgent => 'Mendesak',
        };
    }
}
