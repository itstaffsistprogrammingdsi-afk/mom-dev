<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LocationType;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Location;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LocationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Locations/Index', [
            'locations' => Location::query()
                ->with('branch:id,name,code')
                ->withCount(['meetings' => fn ($query) => $query->withTrashed()])
                ->orderBy('type')
                ->orderBy('name')
                ->get(),
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'locationTypes' => collect(LocationType::cases())->map(fn (LocationType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
            ])->all(),
            'canManage' => $request->user()->hasPermission('admin.manage'),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $validated['code'] = $this->normalizeCode($validated['code'] ?? null);
        $validated['slug'] = $this->uniqueSlug($validated['name']);

        $location = Location::create($validated);

        $audit->log('location.created', $location, 'Menambahkan lokasi bisnis', $validated);

        return back()->with('success', 'Lokasi bisnis ditambahkan.');
    }

    public function update(Request $request, Location $location, AuditLogger $audit): RedirectResponse
    {
        $validated = $this->validatePayload($request, $location);
        $validated['code'] = $this->normalizeCode($validated['code'] ?? null);
        $validated['slug'] = $this->uniqueSlug($validated['name'], $location->id);

        $location->update($validated);

        $audit->log('location.updated', $location, 'Memperbarui lokasi bisnis', $location->getChanges());

        return back()->with('success', 'Lokasi bisnis diperbarui.');
    }

    public function destroy(Location $location, AuditLogger $audit): RedirectResponse
    {
        if ($location->meetings()->withTrashed()->exists()) {
            return back()->with('error', 'Lokasi masih dipakai dokumen. Nonaktifkan lokasi sebagai gantinya.');
        }

        $snapshot = $location->only(['name', 'code', 'type']);
        $location->delete();

        $audit->log('location.deleted', null, 'Menghapus lokasi bisnis', $snapshot);

        return back()->with('success', 'Lokasi bisnis dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?Location $location = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('locations', 'name')->ignore($location?->id)],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('locations', 'code')->ignore($location?->id)],
            'type' => ['required', Rule::enum(LocationType::class)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        $validated['branch_id'] = $validated['branch_id'] ?? null;
        $validated['is_active'] = $request->boolean('is_active', true);

        return $validated;
    }

    private function normalizeCode(?string $code): ?string
    {
        return filled($code) ? mb_strtoupper(trim($code)) : null;
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'lokasi';
        $slug = $base;
        $suffix = 2;

        while (Location::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
