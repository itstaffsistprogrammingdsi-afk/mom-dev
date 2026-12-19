<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Branches/Index', [
            'branches' => Branch::query()
                ->with('head:id,name')
                ->withCount(['divisions', 'users'])
                ->orderBy('name')
                ->get(),
            'heads' => User::query()
                ->where('is_active', true)
                ->where('role', 'kepala_cabang')
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id']),
            'canManage' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeManage($request->user());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:branches,name'],
            'code' => ['nullable', 'string', 'max:20', 'unique:branches,code'],
            'head_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'kepala_cabang')->where('is_active', true)),
            ],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);

        $validated['code'] = filled($validated['code'] ?? null) ? mb_strtoupper(trim($validated['code'])) : null;
        $validated['slug'] = $this->uniqueSlug($validated['name']);

        $branch = Branch::create($validated);

        $audit->log('branch.created', $branch, 'Menambahkan cabang', $validated);

        return back()->with('success', 'Cabang ditambahkan.');
    }

    public function update(Request $request, Branch $branch, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeManage($request->user());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('branches', 'name')->ignore($branch->id)],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('branches', 'code')->ignore($branch->id)],
            'head_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'kepala_cabang')->where('is_active', true)),
            ],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);

        $validated['code'] = filled($validated['code'] ?? null) ? mb_strtoupper(trim($validated['code'])) : null;
        $validated['slug'] = $this->uniqueSlug($validated['name'], $branch->id);

        $branch->update($validated);

        $audit->log('branch.updated', $branch, 'Memperbarui cabang', $branch->getChanges());

        return back()->with('success', 'Cabang diperbarui.');
    }

    public function destroy(Request $request, Branch $branch, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeManage($request->user());

        if ($branch->divisions()->exists() || $branch->users()->exists()) {
            return back()->with('error', 'Cabang masih memiliki divisi atau pengguna. Nonaktifkan saja.');
        }

        $branch->delete();

        $audit->log('branch.deleted', null, 'Menghapus cabang', ['name' => $branch->name]);

        return back()->with('success', 'Cabang dihapus.');
    }

    private function authorizeManage(User $user): void
    {
        abort_unless($user->isSuperAdmin(), 403);
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'cabang';
        $slug = $base;
        $suffix = 2;

        while (Branch::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
