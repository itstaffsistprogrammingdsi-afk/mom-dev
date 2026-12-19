<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentType;
use App\Enums\MeetingType;
use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\MeetingTemplate;
use App\Services\AuditLogger;
use App\Services\TemplateContentFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Templates/Index', [
            'templates' => MeetingTemplate::query()
                ->with('divisions:id,name')
                ->withCount(['meetings' => fn ($query) => $query->withTrashed()])
                ->orderBy('document_type')
                ->orderBy('name')
                ->get(),
            'divisions' => Division::query()->with('branch:id,name')->orderBy('name')->get(['id', 'name', 'branch_id']),
            'documentTypes' => $this->documentTypes(),
            'meetingTypes' => $this->meetingTypes(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, TemplateContentFactory $contentFactory): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $validated['meeting_type'] ??= MeetingType::Other->value;
        $divisionIds = $validated['division_ids'] ?? [];
        unset($validated['division_ids']);
        $type = DocumentType::from($validated['document_type']);
        $content = $contentFactory->default($type);

        $template = MeetingTemplate::create([
            ...$validated,
            'sections' => $contentFactory->sectionTitles($content),
            'content' => $content,
        ]);
        $template->divisions()->sync($divisionIds);

        $audit->log('template.created', $template, 'Menambahkan template dokumen');

        return redirect()
            ->route('admin.templates.edit', $template)
            ->with('success', 'Template dibuat. Lengkapi isi dan strukturnya.');
    }

    public function edit(MeetingTemplate $template, TemplateContentFactory $contentFactory): Response
    {
        $template->load('divisions:id,name');

        return Inertia::render('Admin/Templates/Edit', [
            'template' => $template,
            'divisions' => Division::query()->with('branch:id,name')->orderBy('name')->get(['id', 'name', 'branch_id']),
            'defaultContent' => $template->content ?? $contentFactory->default($template->document_type),
            'documentTypes' => $this->documentTypes(),
            'meetingTypes' => $this->meetingTypes(),
        ]);
    }

    public function update(Request $request, MeetingTemplate $template, AuditLogger $audit, TemplateContentFactory $contentFactory): RedirectResponse
    {
        $validated = $this->validatePayload($request, $template);
        $validated['meeting_type'] ??= MeetingType::Other->value;
        $hasDivisionIds = array_key_exists('division_ids', $validated);
        $divisionIds = $validated['division_ids'] ?? [];
        unset($validated['division_ids']);
        $content = $validated['content'] ?? $template->content;
        unset($validated['content']);

        $template->update([
            ...$validated,
            'sections' => $contentFactory->sectionTitles($content),
            'content' => $content,
        ]);

        if ($hasDivisionIds) {
            $template->divisions()->sync($divisionIds);
        }

        $audit->log('template.updated', $template, 'Memperbarui template dokumen');

        return back()->with('success', 'Template diperbarui.');
    }

    public function destroy(MeetingTemplate $template, AuditLogger $audit): RedirectResponse
    {
        $meetingsCount = $template->meetings()->withTrashed()->count();
        $name = $template->name;

        if ($meetingsCount > 0) {
            $template->delete();

            $audit->log(
                'template.soft_deleted',
                $template,
                'Menghapus template yang dipakai dokumen (soft delete)',
                ['name' => $name, 'meetings_count' => $meetingsCount],
            );

            return back()->with('success', "Template \"{$name}\" dihapus (soft delete) karena masih dipakai {$meetingsCount} dokumen.");
        }

        $template->forceDelete();

        $audit->log(
            'template.deleted',
            null,
            'Menghapus template dokumen',
            ['name' => $name, 'meetings_count' => 0],
        );

        return back()->with('success', 'Template dihapus.');
    }

    public function toggleStatus(MeetingTemplate $template, AuditLogger $audit): RedirectResponse
    {
        $template->update(['is_active' => ! $template->is_active]);

        $audit->log('template.status_updated', $template, 'Mengubah status template dokumen');

        return back()->with('success', 'Status template diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?MeetingTemplate $template = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('meeting_templates', 'name')->whereNull('deleted_at')->ignore($template?->id),
            ],
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'meeting_type' => ['nullable', Rule::enum(MeetingType::class)],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
            'division_ids' => ['nullable', 'array'],
            'division_ids.*' => ['integer', 'distinct', Rule::exists('divisions', 'id')],
            'content' => ['nullable', 'array'],
        ]);
    }

    /**
     * @return array<int, array{value: string, label: string, description: string}>
     */
    private function documentTypes(): array
    {
        return collect(DocumentType::cases())->map(fn (DocumentType $type) => [
            'value' => $type->value,
            'label' => $type->label(),
            'description' => $type->description(),
        ])->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function meetingTypes(): array
    {
        return collect(MeetingType::cases())->map(fn (MeetingType $type) => [
            'value' => $type->value,
            'label' => $type->label(),
        ])->all();
    }
}
