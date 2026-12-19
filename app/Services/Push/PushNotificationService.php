<?php

namespace App\Services\Push;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PushNotificationService
{
    /**
     * @param  array{title?: string, body?: string, data?: array<string, mixed>}  $payload
     */
    public function send(User $user, array $payload): void
    {
        $tokens = $user->deviceTokens()->pluck('token');

        if ($tokens->isEmpty()) {
            return;
        }

        $driver = (string) config('mobile.push.driver', 'null');

        if ($driver === 'log') {
            Log::info('push.notification', [
                'user_id' => $user->id,
                'tokens' => $tokens->count(),
                'payload' => $payload,
            ]);

            return;
        }

        if ($driver !== 'fcm') {
            return;
        }

        $credentials = $this->credentials();

        if ($credentials === null) {
            Log::warning('push.fcm_not_configured', ['user_id' => $user->id]);

            return;
        }

        $accessToken = $this->accessToken($credentials);

        if ($accessToken === null) {
            Log::warning('push.fcm_token_failed', ['user_id' => $user->id]);

            return;
        }

        foreach ($tokens as $token) {
            $this->sendFcmMessage($credentials['project_id'], $accessToken, $token, $payload);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendFcmMessage(string $projectId, string $accessToken, string $token, array $payload): void
    {
        try {
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => [
                        'token' => $token,
                        'notification' => [
                            'title' => (string) ($payload['title'] ?? config('app.name')),
                            'body' => (string) ($payload['body'] ?? ''),
                        ],
                        'data' => collect($payload['data'] ?? [])
                            ->map(fn ($value) => is_scalar($value) ? (string) $value : json_encode($value))
                            ->all(),
                        'android' => ['priority' => 'high'],
                    ],
                ]);

            if ($response->successful()) {
                DeviceToken::query()->where('token', $token)->update(['last_used_at' => now()]);

                return;
            }

            $body = $response->body();

            if (in_array($response->status(), [400, 404], true) && str_contains($body, 'UNREGISTERED')) {
                DeviceToken::query()->where('token', $token)->delete();
            }

            Log::warning('push.fcm_failed', [
                'status' => $response->status(),
                'body' => mb_substr($body, 0, 500),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string}|null
     */
    private function credentials(): ?array
    {
        $path = config('mobile.push.firebase.credentials_path');

        if (is_string($path) && $path !== '' && is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);

            if (is_array($decoded) && filled($decoded['project_id'] ?? null) && filled($decoded['client_email'] ?? null) && filled($decoded['private_key'] ?? null)) {
                return [
                    'project_id' => (string) $decoded['project_id'],
                    'client_email' => (string) $decoded['client_email'],
                    'private_key' => (string) $decoded['private_key'],
                ];
            }
        }

        $projectId = config('mobile.push.firebase.project_id');
        $clientEmail = config('mobile.push.firebase.client_email');
        $privateKey = config('mobile.push.firebase.private_key');

        if (blank($projectId) || blank($clientEmail) || blank($privateKey)) {
            return null;
        }

        return [
            'project_id' => (string) $projectId,
            'client_email' => (string) $clientEmail,
            'private_key' => str_replace('\n', "\n", (string) $privateKey),
        ];
    }

    /**
     * @param  array{project_id: string, client_email: string, private_key: string}  $credentials
     */
    private function accessToken(array $credentials): ?string
    {
        $cacheKey = 'fcm:access_token:'.sha1($credentials['project_id'].'|'.$credentials['client_email']);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($credentials) {
            $now = time();
            $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64UrlEncode((string) json_encode([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $unsigned = $header.'.'.$claims;
            $signature = '';
            $signed = openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);

            if (! $signed) {
                return null;
            }

            $assertion = $unsigned.'.'.$this->base64UrlEncode($signature);

            try {
                $response = Http::asForm()
                    ->timeout(15)
                    ->post('https://oauth2.googleapis.com/token', [
                        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                        'assertion' => $assertion,
                    ]);

                return $response->successful() ? $response->json('access_token') : null;
            } catch (Throwable $exception) {
                report($exception);

                return null;
            }
        });
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
