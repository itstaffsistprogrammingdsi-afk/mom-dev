<?php

namespace App\Enums;

enum AttachmentCategory: string
{
    case Audio = 'audio';
    case Image = 'image';
    case Pdf = 'pdf';
    case Office = 'office';
    case Document = 'document';
    case Other = 'other';
    case Link = 'link';

    public function isPreviewable(): bool
    {
        return in_array($this, [self::Audio, self::Image, self::Pdf], true);
    }
}
