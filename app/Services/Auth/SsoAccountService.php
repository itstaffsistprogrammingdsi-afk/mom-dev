<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SsoAccountService
{
    /**
     * @var array<string, array{column: string, label: string}>
     */
    private const PROVIDERS = [
        'google' => ['column' => 'google_id', 'label' => 'Google'],
        'keycloak' => ['column' => 'keycloak_id', 'label' => 'Keycloak'],
    ];

    /**
     * @param  array{email?: mixed, email_verified?: mixed, provider_id?: mixed, name?: mixed, avatar?: mixed}  $profile
     */
    public function resolve(string $provider, array $profile): User
    {
        $config = self::PROVIDERS[$provider] ?? throw new InvalidArgumentException("Unsupported SSO provider [{$provider}].");

        $column = $config['column'];
        $label = $config['label'];
        $email = strtolower(trim((string) ($profile['email'] ?? '')));

        if ($email === '') {
            throw new SsoException("Akun {$label} tidak memiliki email.");
        }

        if (($profile['email_verified'] ?? null) !== true) {
            throw new SsoException("Email {$label} belum terverifikasi.");
        }

        $providerId = trim((string) ($profile['provider_id'] ?? ''));

        if ($providerId === '') {
            throw new SsoException("Identitas {$label} tidak valid.");
        }

        $user = User::query()->where($column, $providerId)->first();

        if ($user === null) {
            $user = User::query()->where('email', $email)->first();

            if ($user !== null) {
                if ($user->email_verified_at === null) {
                    throw new SsoException('Email akun Anda belum terverifikasi. Hubungi administrator.');
                }

                if (filled($user->{$column}) && (string) $user->{$column} !== $providerId) {
                    throw new SsoException("Akun Anda sudah ditautkan ke identitas {$label} lain.");
                }
            }
        }

        if ($user !== null && ! $user->is_active) {
            throw new SsoException('Akun Anda tidak aktif. Hubungi administrator.');
        }

        if ($user === null) {
            if (! config("services.{$provider}.auto_provision", false)) {
                throw new SsoException("Akun {$label} Anda belum terdaftar. Hubungi administrator.");
            }

            $user = User::create([
                'name' => (string) ($profile['name'] ?? $email),
                'email' => $email,
                'password' => Str::random(40),
                'role' => 'member',
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        }

        $attributes = [
            $column => $providerId,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'last_login_at' => now(),
        ];

        if (filled($profile['avatar'] ?? null)) {
            $attributes['avatar'] = $profile['avatar'];
        }

        $user->forceFill($attributes)->save();

        return $user;
    }
}
