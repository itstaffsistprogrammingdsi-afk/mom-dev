<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MobileAppController extends Controller
{
    public function download(): BinaryFileResponse
    {
        $path = self::latestApk();

        abort_if($path === null, 404, 'APK belum tersedia.');

        return response()->download($path, 'meet-go-'.date('Ymd', (int) filemtime($path)).'.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }

    public static function downloadUrl(): ?string
    {
        $url = config('mobile.apk_url');

        if (is_string($url) && $url !== '') {
            return $url;
        }

        return self::latestApk() !== null ? route('mobile.apk') : null;
    }

    public static function latestApk(): ?string
    {
        $path = config('mobile.apk_path');

        if (is_string($path) && $path !== '' && is_file($path)) {
            return $path;
        }

        $directory = config('mobile.apk_directory', storage_path('app/builds'));
        $files = glob(rtrim((string) $directory, DIRECTORY_SEPARATOR).'/*.apk') ?: [];

        usort($files, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));

        return $files[0] ?? null;
    }
}
