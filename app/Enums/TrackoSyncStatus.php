<?php

namespace App\Enums;

enum TrackoSyncStatus: string
{
    case Idle = 'idle';
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Partial = 'partial';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Idle => 'Belum dikirim',
            self::Queued => 'Menunggu antrean',
            self::Processing => 'Sedang dikirim',
            self::Completed => 'Selesai',
            self::Partial => 'Sebagian gagal',
            self::Failed => 'Gagal',
        };
    }
}
