<?php

namespace App\Services\Tracko;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TrackoUserLinker
{
    public function __construct(private TrackoClient $tracko) {}

    /**
     * @return array{linked: int, created: int, already: int, unmatched: int, candidates: int}
     */
    public function sync(User $actor, bool $createMissing = true): array
    {
        $candidates = collect($this->tracko->assignmentDirectory($actor))
            ->filter(fn ($candidate) => is_array($candidate)
                && filled($candidate['email'] ?? null)
                && filled($candidate['id'] ?? null))
            ->keyBy(fn (array $candidate) => mb_strtolower(trim((string) $candidate['email'])));

        $users = User::query()
            ->get()
            ->keyBy(fn (User $user) => mb_strtolower(trim((string) $user->email)));

        $defaultBranch = Branch::query()
            ->where('slug', config('services.tracko.default_branch', 'dsi'))
            ->first()
            ?? Branch::query()->orderBy('id')->first();

        $divisions = Division::query()
            ->when($defaultBranch !== null, fn ($query) => $query->where('branch_id', $defaultBranch->id))
            ->get()
            ->keyBy(fn (Division $division) => mb_strtolower(trim((string) $division->name)));

        $linked = 0;
        $created = 0;
        $already = 0;

        foreach ($candidates as $email => $candidate) {
            $trackoUserId = (string) $candidate['id'];
            $user = $users->get($email);

            if ($user) {
                if ($user->tracko_user_id === $trackoUserId) {
                    $already++;

                    continue;
                }

                $user->forceFill([
                    'tracko_user_id' => $trackoUserId,
                    'tracko_linked_at' => now(),
                ])->save();

                $linked++;

                continue;
            }

            if (! $createMissing) {
                continue;
            }

            $name = trim((string) ($candidate['name'] ?? ''));
            $name = $name !== '' ? $name : (string) Str::before($email, '@');

            // Imported accounts cannot log in until they reset their password.
            // Hash the random placeholder with a low bcrypt cost so importing
            // hundreds of users does not block a web request for minutes.
            $passwordHash = Hash::make(Str::random(40), ['rounds' => 4]);

            $divisionId = $this->divisionId($candidate['division_names'] ?? [], $divisions, $defaultBranch?->id);
            $divisionBranchId = $divisionId !== null
                ? Division::query()->whereKey($divisionId)->value('branch_id')
                : $defaultBranch?->id;

            $id = DB::table('users')->insertGetId([
                'name' => $name,
                'email' => $email,
                'password' => $passwordHash,
                'role' => UserRole::Member->value,
                'role_id' => Role::forBase(UserRole::Member)->id,
                'job_title' => $this->jobTitle($candidate['roles'] ?? []),
                'branch_id' => $divisionBranchId,
                'division_id' => $divisionId,
                'is_active' => true,
                'email_verified_at' => now(),
                'tracko_user_id' => $trackoUserId,
                'tracko_linked_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $users->put($email, User::query()->findOrFail($id));
            $created++;
        }

        return [
            'linked' => $linked,
            'created' => $created,
            'already' => $already,
            'unmatched' => User::query()->whereNull('tracko_user_id')->count(),
            'candidates' => $candidates->count(),
        ];
    }

    /**
     * @param  array<int, mixed>  $divisionNames
     * @param  Collection<string, Division>  $divisions
     */
    private function divisionId(array $divisionNames, $divisions, ?int $defaultBranchId): ?int
    {
        $name = collect($divisionNames)
            ->map(fn ($name) => is_string($name) ? trim($name) : '')
            ->first(fn (string $name) => $name !== '');

        if (! $name) {
            return null;
        }

        $key = mb_strtolower($name);
        $division = $divisions->get($key);

        if ($division) {
            return $division->id;
        }

        $baseSlug = Str::slug($name) ?: 'divisi';
        $slug = $baseSlug;
        $suffix = 2;

        while (Division::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        $division = Division::create([
            'branch_id' => $defaultBranchId,
            'name' => $name,
            'slug' => $slug,
        ]);

        $divisions->put($key, $division);

        return $division->id;
    }

    /**
     * Tracko's access roles are the only role information exposed by the
     * directory API. Preserve the meaningful ones as a display title without
     * granting additional Meet-Go permissions.
     *
     * @param  array<int, mixed>  $roles
     */
    private function jobTitle(array $roles): ?string
    {
        $roles = collect($roles)
            ->map(fn ($role) => is_string($role) ? mb_strtolower(trim($role)) : '')
            ->filter();

        return match (true) {
            $roles->contains('manager') => 'Manager',
            $roles->contains('admin'), $roles->contains('super_admin') => 'Admin',
            $roles->contains('hrd') => 'HRD',
            default => null,
        };
    }
}
