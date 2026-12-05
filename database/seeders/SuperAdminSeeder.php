<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $name = trim((string) config('services.super_admin.name'));
        $email = strtolower(trim((string) config('services.super_admin.email')));
        $password = (string) config('services.super_admin.password');

        if ($email === '') {
            $this->command?->warn('SUPER_ADMIN_EMAIL belum diisi; akun Super Admin dilewati.');

            return;
        }

        if ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException(
                'SUPER_ADMIN_NAME dan SUPER_ADMIN_EMAIL wajib berupa nilai yang valid.'
            );
        }

        if (strlen($password) < 12) {
            throw new RuntimeException(
                'SUPER_ADMIN_PASSWORD wajib diisi dan minimal 12 karakter.'
            );
        }

        // Idempotent: seeding ulang tidak mengganti password akun yang sudah
        // diubah melalui aplikasi.
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password !== '' ? Hash::make($password) : Hash::make(str()->random(40)),
                'role' => UserRole::SuperAdmin,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        if (! $user->wasRecentlyCreated) {
            $attributes = ['role' => UserRole::SuperAdmin, 'is_active' => true];

            if ($user->name !== $name) {
                $attributes['name'] = $name;
            }

            $user->forceFill($attributes)->saveQuietly();
        }
    }
}
