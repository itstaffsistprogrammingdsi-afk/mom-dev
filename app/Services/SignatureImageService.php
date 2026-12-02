<?php

namespace App\Services;

use App\Models\MeetingSignature;
use Illuminate\Support\Facades\Storage;

class SignatureImageService
{
    public function croppedPath(MeetingSignature $signature): ?string
    {
        $path = $signature->signature_path;

        if (blank($path)) {
            return null;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            return null;
        }

        $absolutePath = $disk->path($path);
        $derivedPath = dirname($path).'/cropped-'.sha1($path.'|'.$disk->lastModified($path).'|'.$disk->size($path)).'.png';

        if ($disk->exists($derivedPath)) {
            return $derivedPath;
        }

        $contents = @file_get_contents($absolutePath);

        if ($contents === false) {
            return $path;
        }

        $image = @imagecreatefromstring($contents);

        if (! $image) {
            return $path;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $bounds = $this->inkBounds($image, $width, $height);

        if ($bounds === null) {
            imagedestroy($image);

            return $path;
        }

        [$left, $top, $right, $bottom] = $this->withPadding($bounds, $width, $height);

        if ($left === 0 && $top === 0 && $right === $width && $bottom === $height) {
            imagedestroy($image);

            return $path;
        }

        $croppedWidth = max(1, $right - $left);
        $croppedHeight = max(1, $bottom - $top);
        $cropped = imagecreatetruecolor($croppedWidth, $croppedHeight);
        $white = imagecolorallocate($cropped, 255, 255, 255);
        imagefill($cropped, 0, 0, $white);
        imagecopy($cropped, $image, 0, 0, $left, $top, $croppedWidth, $croppedHeight);

        $disk->makeDirectory(dirname($derivedPath));
        imagepng($cropped, $disk->path($derivedPath), 9);

        imagedestroy($cropped);
        imagedestroy($image);

        return $derivedPath;
    }

    public function dataUri(MeetingSignature $signature): ?string
    {
        $path = $this->croppedPath($signature);

        if ($path === null) {
            return null;
        }

        $contents = Storage::disk('local')->get($path);

        return 'data:image/png;base64,'.base64_encode($contents);
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int}|null
     */
    private function inkBounds(\GdImage $image, int $width, int $height): ?array
    {
        $minX = $width;
        $minY = $height;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgba = imagecolorsforindex($image, imagecolorat($image, $x, $y));

                if (($rgba['alpha'] ?? 0) >= 120) {
                    continue;
                }

                if ($rgba['red'] >= 245 && $rgba['green'] >= 245 && $rgba['blue'] >= 245) {
                    continue;
                }

                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);
            }
        }

        if ($maxX < 0 || $maxY < 0) {
            return null;
        }

        return [$minX, $minY, $maxX + 1, $maxY + 1];
    }

    /**
     * @param  array{0: int, 1: int, 2: int, 3: int}  $bounds
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function withPadding(array $bounds, int $width, int $height): array
    {
        [$left, $top, $right, $bottom] = $bounds;
        $padding = (int) max(8, round(min($width, $height) * 0.04));

        return [
            max(0, $left - $padding),
            max(0, $top - $padding),
            min($width, $right + $padding),
            min($height, $bottom + $padding),
        ];
    }
}
