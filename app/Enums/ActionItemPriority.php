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

    public function rank(): int
    {
        return match ($this) {
            self::Urgent => 1,
            self::Medium => 2,
            self::Low => 3,
        };
    }
}
