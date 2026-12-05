<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Division;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DivisionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Divisions/Index', [
            'divisions' => Division::query()
                ->withCount(['users', 'meetings'])
                ->with(['head:id,name', 'branch:id,name,code'])
                ->when($request->integer('branch'), fn ($query, $branch) => $query->where('branch_id', $branch))
                ->orderBy('branch_id')
                ->orderBy('name')
                ->get(),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name', 'code', 'is_active']),
            'users' => User::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id']),
            'canManage' => $request->user()->isSuperAdmin(),
            'filters' => $request->only('branch'),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeManage($request->user());

        $branchId = $request->integer('branch_id');
        $validated = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('divisions', 'name')->where(fn ($query) => $query->where('branch_id', $branchId)),
            ],
            'description' => ['nullable', 'string'],
            'head_id' => ['nullable', 'exists:users,id'],
        ]);

        $this->assertHeadInBranch($validated['head_id'] ?? null, $branchId);
        $validated['slug'] = $this->uniqueSlug($validated['name'], $branchId);

        $division = Division::create($validated);

        $audit->log('division.created', $division, 'Menambahkan divisi', $validated);

        return back()->with('success', 'Divisi ditambahkan.');
    }

    public function update(Request $request, Division $division, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeManage($request->user());

        $branchId = $request->integer('branch_id');
        $validated = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('divisions', 'name')
                    ->where(fn ($query) => $query->where('branch_id', $branchId))
                    ->ignore($division->id),
            ],
            'description' => ['nullable', 'string'],
            'head_id' => ['nullable', 'exists:users,id'],
        ]);

        $this->assertHeadInBranch($validated['head_id'] ?? null, $branchId);

        if ($division->name !== $validated['name']) {
            $validated['slug'] = $this->uniqueSlug($validated['name'], $branchId, $division->id);
        }

        $branchChanged = (int) $division->branch_id !== (int) $branchId;
        $division->update($validated);

        if ($branchChanged) {
            User::query()
                ->where('division_id', $division->id)
                ->update(['branch_id' => $branchId]);
        }

        $audit->log('division.updated', $division, 'Memperbarui divisi', $division->getChanges());

        return back()->with('success', 'Divisi diperbarui.');
    }

    public function destroy(Request $request, Division $division, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeManage($request->user());

        $hasReferences = $division->users()->exists()
            || $division->meetings()->exists()
            || DB::table('action_items')->where('division_id', $division->id)->exists()
            || DB::table('quick_notes')->where('division_id', $division->id)->exists()
            || DB::table('ai_summaries')->where('division_id', $division->id)->exists()
            || DB::table('tags')->where('type', 'division')->where('target_id', $division->id)->exists();

        if ($hasReferences) {
            return back()->with('error', 'Divisi masih memiliki pengguna, dokumen, tugas, atau referensi lain.');
        }

        $division->delete();

        $audit->log('division.deleted', null, 'Menghapus divisi', ['name' => $division->name]);

        return back()->with('success', 'Divisi dihapus.');
    }

    private function authorizeManage(User $user): void
    {
        abort_unless($user->isAdmin(), 403);
    }

    private function assertHeadInBranch(?int $headId, int $branchId): void
    {
        if ($headId === null) {
            return;
        }

        $matches = User::query()
            ->whereKey($headId)
            ->where('branch_id', $branchId)
            ->exists();

        if (! $matches) {
            throw ValidationException::withMessages([
                'head_id' => 'Kepala divisi harus pengguna aktif di cabang yang sama.',
            ]);
        }
    }

    private function uniqueSlug(string $name, int $branchId, ?int $ignoreId = null): string
    {
        $branch = Branch::query()->find($branchId);
        $base = Str::slug(($branch?->code ?: $branch?->slug).' '.$name) ?: 'divisi';
        $slug = $base;
        $suffix = 2;

        while (Division::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
