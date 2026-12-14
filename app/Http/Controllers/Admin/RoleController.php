<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Roles/Index', [
            'roles' => Role::query()
                ->withCount('users')
                ->orderBy('name')
                ->get()
                ->sortByDesc(fn (Role $role) => (bool) $role->is_system)
                ->values()
                ->map(fn (Role $role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'slug' => $role->slug,
                    'description' => $role->description,
                    'base_role' => $role->base_role->value,
                    'base_role_label' => $role->base_role->label(),
                    'permissions' => $role->permissions ?? [],
                    'is_system' => $role->is_system,
                    'users_count' => $role->users_count,
                ])
                ->all(),
            'permissions' => Permission::options(),
            'canManage' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'base_role' => ['required', Rule::in($this->customBaseRoles())],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(Permission::values())],
        ]);

        Role::create([
            'name' => $validated['name'],
            'slug' => $this->uniqueSlug($validated['name']),
            'description' => $validated['description'] ?? null,
            'base_role' => UserRole::from($validated['base_role']),
            'permissions' => $this->normalizePermissions($validated['permissions'] ?? []),
            'is_system' => false,
        ]);

        return back()->with('success', 'Peran berhasil dibuat.');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_if($role->base_role === UserRole::SuperAdmin, 422, 'Peran Super Admin tidak dapat diubah.');

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(Permission::values())],
        ]);

        $attributes = [];

        if (! $role->is_system && array_key_exists('name', $validated)) {
            $attributes['name'] = $validated['name'];
        }

        if (array_key_exists('description', $validated)) {
            $attributes['description'] = $validated['description'];
        }

        if (array_key_exists('permissions', $validated)) {
            $attributes['permissions'] = $this->normalizePermissions($validated['permissions'] ?? []);
        }

        $role->update($attributes);

        return back()->with('success', 'Peran diperbarui.');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_if($role->is_system, 422, 'Peran sistem tidak dapat dihapus.');
        abort_if($role->users()->exists(), 422, 'Peran masih dipakai pengguna.');

        $role->delete();

        return back()->with('success', 'Peran dihapus.');
    }

    /**
     * @return array<int, string>
     */
    private function customBaseRoles(): array
    {
        return collect(UserRole::cases())
            ->reject(fn (UserRole $role) => $role === UserRole::SuperAdmin)
            ->map(fn (UserRole $role) => $role->value)
            ->values()
            ->all();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'peran';
        $slug = $base;
        $counter = 2;

        while (Role::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    private function normalizePermissions(array $permissions): array
    {
        return array_values(array_unique($permissions));
    }
}
