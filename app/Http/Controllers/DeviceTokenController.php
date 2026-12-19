<?php

namespace App\Http\Controllers;

use App\Models\DeviceToken;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeviceTokenController extends Controller
{
    public function store(Request $request, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
            'platform' => ['nullable', Rule::in(['android', 'ios'])],
            'device_name' => ['nullable', 'string', 'max:255'],
            'app_version' => ['nullable', 'string', 'max:50'],
        ]);

        $device = DeviceToken::query()->updateOrCreate(
            ['token' => $validated['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $validated['platform'] ?? 'android',
                'device_name' => $validated['device_name'] ?? null,
                'app_version' => $validated['app_version'] ?? null,
                'last_used_at' => now(),
            ],
        );

        $audit->log('device.registered', null, 'Mendaftarkan perangkat untuk push', [
            'platform' => $device->platform,
            'device_name' => $device->device_name,
            'app_version' => $device->app_version,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Perangkat terdaftar.', 'device' => $device], 201);
        }

        return back()->with('success', 'Perangkat terdaftar untuk notifikasi.');
    }

    public function destroy(Request $request, DeviceToken $deviceToken, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        abort_unless((int) $deviceToken->user_id === (int) $request->user()->id, 403);

        $deviceToken->delete();

        $audit->log('device.unregistered', null, 'Menghapus perangkat dari push', [
            'platform' => $deviceToken->platform,
            'device_name' => $deviceToken->device_name,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Perangkat dihapus.']);
        }

        return back()->with('success', 'Perangkat dihapus.');
    }
}
