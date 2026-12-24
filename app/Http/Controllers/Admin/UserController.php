<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Tracko\TrackoClient;
use App\Services\Tracko\TrackoException;
use App\Services\Tracko\TrackoUserLinker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->with(['division:id,name', 'branch:id,name', 'roleModel:id,name,base_role'])
            ->when(! $request->user()->isSuperAdmin(), fn ($query) => $query->where('role', '!=', UserRole::SuperAdmin->value))
            ->when($request->integer('branch'), fn ($query, $branch) => $query->where('branch_id', $branch))
            ->when($request->string('search')->toString(), fn ($query, $search) => $query->where(
                fn ($query) => $query
                    ->whereLike('name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('email', "%{$search}%", caseSensitive: false)
            ))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'divisions' => Division::query()->with('branch:id,name')->orderBy('name')->get(['id', 'name', 'branch_id']),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'roles' => $this->availableRoles($request->user()),
            'filters' => $request->only('search', 'branch'),
            'tracko' => [
                'configured' => app(TrackoClient::class)->configured(),
                'linked' => User::query()->whereNotNull('tracko_user_id')->count(),
                'total' => User::query()->count(),
            ],
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)],
            'role' => ['nullable', Rule::enum(UserRole::class), 'required_without:role_id'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id', 'required_without:role'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $role = $this->resolveRole($validated);
        $this->normalizeBranchAssignment($validated, $role->base_role);
        $this->authorizeRoleChange($request->user(), $role->base_role);

        $user = User::create([
            ...$validated,
            'role' => $role->base_role,
            'role_id' => $role->id,
            'email_verified_at' => now(),
        ]);

        $audit->log('user.created', $user, 'Menambahkan pengguna');

        return back()->with('success', 'Pengguna ditambahkan.');
    }

    public function update(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', Password::min(8)],
            'role' => ['nullable', Rule::enum(UserRole::class), 'required_without:role_id'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id', 'required_without:role'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $role = $this->resolveRole($validated);
        $this->normalizeBranchAssignment($validated, $role->base_role, $user);

        abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);
        $this->authorizeRoleChange($request->user(), $role->base_role);

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $wasSuperAdmin = $user->isSuperAdmin();
        $user->update([
            ...$validated,
            'role' => $role->base_role,
            'role_id' => $role->id,
        ]);

        if ($wasSuperAdmin && ! $user->isSuperAdmin() && $this->superAdminCount() === 0) {
            $user->update(['role' => UserRole::SuperAdmin]);
            abort(422, 'Super Admin terakhir tidak dapat diturunkan rolenya.');
        }

        $audit->log('user.updated', $user, 'Memperbarui data pengguna', $user->getChanges());

        return back()->with('success', 'Data pengguna diperbarui.');
    }

    public function destroy(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);

        if ($user->isSuperAdmin() && $this->superAdminCount() <= 1) {
            return back()->with('error', 'Super Admin terakhir tidak dapat dihapus.');
        }

        if ($user->meetingsCreated()->withTrashed()->exists()) {
            return back()->with('error', 'Pengguna masih memiliki notulen atau dokumen. Nonaktifkan saja.');
        }

        if ($user->quickNotes()->exists()) {
            return back()->with('error', 'Pengguna masih memiliki catatan cepat. Nonaktifkan saja.');
        }

        if ($user->actionItems()->exists()) {
            return back()->with('error', 'Pengguna masih menjadi PIC tindak lanjut. Ganti PIC terlebih dahulu.');
        }

        $audit->log('user.deleted', null, 'Menghapus pengguna', [
            'name' => $user->name,
            'email' => $user->email,
        ]);

        $user->delete();

        return back()->with('success', 'Pengguna dihapus.');
    }

    public function syncTracko(
        Request $request,
        TrackoClient $tracko,
        TrackoUserLinker $linker,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_unless($request->user()->isAdmin(), 403);

        if (! $tracko->configured()) {
            return back()->with('error', 'Integrasi Tracko belum dikonfigurasi.');
        }

        try {
            $result = $linker->sync($request->user());
        } catch (TrackoException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $audit->log('user.tracko_synced', null, 'Sinkronisasi pengguna dengan Tracko', $result);

        return back()->with(
            'success',
            "{$result['created']} pengguna baru diimpor, {$result['linked']} dihubungkan, {$result['already']} sudah tertaut, {$result['unmatched']} belum cocok dengan Tracko."
        );
    }

    /**
     * Pastikan cabang user konsisten dengan divisi dan role.
     *
     * @param  array<string, mixed>  $validated
     */
    private function normalizeBranchAssignment(array &$validated, UserRole $role, ?User $user = null): void
    {
        if ($role === UserRole::SuperAdmin) {
            $validated['branch_id'] = null;
            $validated['division_id'] = null;

            return;
        }

        $division = isset($validated['division_id']) && $validated['division_id'] !== null
            ? Division::query()->find($validated['division_id'])
            : null;

        if ($user !== null && ! array_key_exists('branch_id', $validated)) {
            $validated['branch_id'] = $user->branch_id;
        }

        if ($division !== null) {
            if (isset($validated['branch_id']) && $validated['branch_id'] !== null
                && (int) $validated['branch_id'] !== (int) $division->branch_id) {
                throw ValidationException::withMessages([
                    'division_id' => 'Divisi harus berada di cabang yang dipilih.',
                ]);
            }

            $validated['branch_id'] = $division->branch_id;
        }

        if ($role === UserRole::KepalaCabang && blank($validated['branch_id'] ?? null)) {
            throw ValidationException::withMessages([
                'branch_id' => 'Kepala Cabang wajib memiliki cabang.',
            ]);
        }
    }

    /**
     * Admin biasa tidak boleh membuat atau mengubah akun Super Admin agar
     * pemegang akses tertinggi tetap terkontrol.
     */
    private function authorizeRoleChange(User $actor, UserRole $role): void
    {
        abort_if($role === UserRole::SuperAdmin && ! $actor->isSuperAdmin(), 403);
    }

    private function superAdminCount(): int
    {
        return User::query()->where('role', UserRole::SuperAdmin->value)->count();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function availableRoles(User $actor): array
    {
        $roles = Role::query()
            ->orderBy('name')
            ->get();

        if (! $actor->isSuperAdmin()) {
            $roles = $roles->reject(fn (Role $role) => $role->slug === UserRole::SuperAdmin->value
                || $role->base_role === UserRole::SuperAdmin);
        }

        return $roles
            ->sortByDesc(fn (Role $role) => (bool) $role->is_system)
            ->values()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'value' => $role->base_role->value,
                'label' => $role->name,
                'base_role' => $role->base_role->value,
                'is_system' => $role->is_system,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveRole(array $validated): Role
    {
        return isset($validated['role_id'])
            ? Role::query()->findOrFail($validated['role_id'])
            : Role::forBase(UserRole::from($validated['role']));
    }
}
