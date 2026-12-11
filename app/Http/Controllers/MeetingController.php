<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\Confidentiality;
use App\Enums\DocumentPriority;
use App\Enums\DocumentType;
use App\Enums\MeetingType;
use App\Enums\Permission;
use App\Models\ActionItem;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\MeetingTemplate;
use App\Models\MeetingVersion;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\MeetingFinalizedNotification;
use App\Services\AuditLogger;
use App\Services\CollabAvailability;
use App\Services\CollabTokenService;
use App\Services\E2ePayloadValidator;
use App\Services\Exports\TiptapHtmlRenderer;
use App\Services\MeetingContentParser;
use App\Services\MeetingNumberGenerator;
use App\Services\MeetingTagSynchronizer;
use App\Services\MeetingVersionService;
use App\Services\Notifications\MeetingRecipientResolver;
use App\Services\TemplateContentFactory;
use App\Services\TipTapContentSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MeetingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->only(['search', 'scope', 'division', 'topic', 'status', 'priority', 'type', 'document_type', 'from', 'to']);
        $scope = in_array($filters['scope'] ?? null, ['all', 'involved', 'mine'], true) ? $filters['scope'] : 'all';
        $filters['scope'] = $scope;

        $search = trim((string) ($filters['search'] ?? ''));
        $base = $this->applyMeetingScope(Meeting::query()->visibleTo($user), $scope, $user);

        if ($search !== '') {
            $meetings = (clone $base)
                ->filter(collect($filters)->except(['search', 'scope'])->all())
                ->searchText($search)
                ->select([
                    'id', 'title', 'document_type', 'meeting_type', 'division_id', 'created_by', 'notetaker_name',
                    'scheduled_at', 'status', 'confidentiality',
                ])
                ->with(['division:id,name', 'creator:id,name'])
                ->orderByRaw("ts_rank(search_vector, websearch_to_tsquery('simple', ?)) DESC", [$search])
                ->orderByDesc('scheduled_at')
                ->paginate(12)
                ->withQueryString();
        } else {
            $meetings = $base
                ->filter(collect($filters)->except('scope')->all())
                ->select([
                    'id', 'title', 'document_type', 'meeting_type', 'division_id', 'created_by', 'notetaker_name',
                    'scheduled_at', 'status', 'confidentiality',
                ])
                ->with(['division:id,name', 'creator:id,name'])
                ->orderByDesc('scheduled_at')
                ->paginate(12)
                ->withQueryString();
        }

        $meetings->loadMissing(['division:id,name', 'creator:id,name']);

        return Inertia::render('Meetings/Index', [
            'meetings' => $meetings,
            'filters' => $filters,
            'divisions' => Division::query()->with('branch:id,name')->orderBy('name')->get(['id', 'name', 'branch_id']),
            'topics' => Topic::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'documentTypes' => collect(DocumentType::cases())->map(fn (DocumentType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
            ]),
            'canCreate' => $user->canWriteMinutes(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Meeting::class);

        $contentFactory = app(TemplateContentFactory::class);

        $templates = MeetingTemplate::query()
            ->where('is_active', true)
            ->orderByRaw("CASE document_type WHEN 'meeting' THEN 1 WHEN 'proposal' THEN 2 WHEN 'report' THEN 3 WHEN 'brochure' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->get()
            ->each(function (MeetingTemplate $template) use ($contentFactory) {
                $template->content ??= $contentFactory->default($template->document_type);
            });

        return Inertia::render('Meetings/Create', [
            'templates' => $templates,
            'divisions' => $this->availableDivisions($request->user()),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'division_id', 'job_title', 'role']),
            'topics' => Topic::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'defaultContent' => $contentFactory->default(DocumentType::Meeting),
            'documentTypes' => collect(DocumentType::cases())->map(fn (DocumentType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
                'description' => $type->description(),
            ]),
            'creatorName' => $request->user()->name,
            'approverName' => config('app.default_approver_name'),
            'signatures' => [],
        ]);
    }

    public function store(
        Request $request,
        MeetingContentParser $parser,
        MeetingTagSynchronizer $tagger,
        AuditLogger $audit,
        TipTapContentSanitizer $sanitizer,
        E2ePayloadValidator $e2e,
    ): RedirectResponse {
        $this->authorize('create', Meeting::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'nomor_notulensi' => ['nullable', 'string', 'max:255'],
            'editor_mode' => ['nullable', Rule::in(['docs', 'sheet'])],
            'meeting_type' => ['required', Rule::enum(MeetingType::class)],
            'meeting_template_id' => ['nullable', 'exists:meeting_templates,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'notetaker_name' => ['nullable', 'string', 'max:255'],
            'scheduled_at' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'meeting_link' => ['nullable', 'url', 'max:255'],
            'agenda' => ['nullable', 'string'],
            'confidentiality' => ['required', Rule::enum(Confidentiality::class)],
            'priority' => ['nullable', Rule::enum(DocumentPriority::class)],
            'participant_ids' => ['nullable', 'array'],
            'participant_ids.*' => ['integer', 'exists:users,id'],
            'participant_attendance' => ['nullable', 'array'],
            'participant_attendance.*' => ['string', Rule::enum(AttendanceStatus::class)],
            'content' => ['nullable', 'array'],
            'e2e' => ['nullable', 'array'],
        ]);

        $this->assertMeetingDivisionScope($request->user(), $validated);

        $template = filled($validated['meeting_template_id'] ?? null)
            ? MeetingTemplate::query()->find($validated['meeting_template_id'])
            : null;

        $documentType = $template?->document_type ?? DocumentType::Meeting;

        $e2eMaterial = $validated['e2e'] ?? null;
        $isE2e = is_array($e2eMaterial);
        $material = null;
        $content = $validated['content'] ?? null;
        $contentText = null;

        if ($isE2e) {
            $material = $e2e->validateKeyMaterial($e2eMaterial);
            $e2e->assertWrapper($content);
        } else {
            $e2e->assertNotWrapper($content);
            $content = $sanitizer->sanitize(
                $content
                ?? $template?->content
                ?? app(TemplateContentFactory::class)->default($documentType)
            );
            $contentText = $parser->parse($content)['text'];
        }

        $division = Division::query()->find($validated['division_id'] ?? null);
        $nomor = trim((string) ($validated['nomor_notulensi'] ?? ''))
            ?: app(MeetingNumberGenerator::class)->generate($division, $validated['scheduled_at'] ?? null);

        $validated['notetaker_name'] = filled($validated['notetaker_name'] ?? null)
            ? trim($validated['notetaker_name'])
            : $request->user()->name;

        $meeting = Meeting::create([
            ...collect($validated)->except(['participant_ids', 'participant_attendance', 'content', 'e2e'])->all(),
            'nomor_notulensi' => $nomor,
            'editor_mode' => $validated['editor_mode'] ?? 'sheet',
            'document_type' => $documentType->value,
            'priority' => $validated['priority'] ?? DocumentPriority::Medium->value,
            'created_by' => $request->user()->id,
            'content' => $content,
            'content_text' => $contentText,
            'is_e2e_encrypted' => $isE2e,
            'e2e_wrapped_key' => $material['wrapped_key'] ?? null,
            'e2e_kdf_salt' => $material['kdf_salt'] ?? null,
            'e2e_kdf_iterations' => $material['kdf_iterations'] ?? null,
            'e2e_version' => $material['version'] ?? 1,
            'content_updated_at' => now(),
        ]);

        $participants = User::query()->whereIn('id', $validated['participant_ids'] ?? [])->get();

        foreach ($participants as $participant) {
            $attendance = AttendanceStatus::tryFrom((string) ($validated['participant_attendance'][$participant->id] ?? ''))
                ?? AttendanceStatus::Invited;

            $meeting->participants()->create([
                'user_id' => $participant->id,
                'name' => $participant->name,
                'email' => $participant->email,
                'attendance' => $attendance,
            ]);
        }

        if (! $isE2e) {
            $tagger->sync($meeting, $content, $request->user()->id);
        }

        $audit->log('meeting.created', $meeting, 'Membuat notulen baru', meetingId: $meeting->id);

        if ($isE2e) {
            $audit->log('meeting.encryption_enabled', $meeting, 'Mengaktifkan enkripsi dokumen', meetingId: $meeting->id);
        }

        return redirect()->route('meetings.show', $meeting)
            ->with('success', 'Notulen berhasil dibuat.');
    }

    public function show(Request $request, Meeting $meeting, AuditLogger $audit, TiptapHtmlRenderer $renderer): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->can('view', $meeting) && $meeting->shareInvites()->where('user_id', $user->id)->exists()) {
            return redirect()->route('meetings.share-unlock', $meeting);
        }

        $this->authorize('view', $meeting);

        if ($meeting->confidentiality === Confidentiality::Secret) {
            $audit->log('meeting.viewed', $meeting, 'Melihat notulen rahasia', meetingId: $meeting->id);
        }

        $meeting->load([
            'division:id,name',
            'creator:id,name',
            'approvedBy:id,name',
            'approver:id,name',
            'template:id,name,document_type',
            'participants.user:id,name,email,job_title,role',
            'tags',
            'decisions.topic:id,name,slug',
            'actionItems.pic:id,name,job_title,role',
            'actionItems.division:id,name',
            'actionItems.feedback.user:id,name,job_title,role',
            'summaries' => fn ($query) => $query->latest('version')->limit(5),
            'attachments',
            'versions' => fn ($query) => $query
                ->select(['id', 'meeting_id', 'version', 'reason', 'created_at'])
                ->latest('version')
                ->limit(10),
            'signatures',
        ]);

        $signatures = $this->signaturePayload($meeting);
        $meeting->makeHidden('signatures');

        $meeting->actionItems->each(function (ActionItem $item) use ($user) {
            if (! $item->isContentVisibleTo($user)) {
                $item->makeHidden('feedback');
            }
        });

        $canManage = $user->can('update', $meeting);
        $canReviewEditRequests = $user->can('reviewEditRequest', $meeting);
        $editRequest = $meeting->editRequests()->where('user_id', $user->id)->first();
        $editRequests = $canReviewEditRequests
            ? $meeting->editRequests()
                ->with(['user:id,name,job_title,role', 'reviewer:id,name'])
                ->latest()
                ->get()
            : collect();

        return Inertia::render('Meetings/Show', [
            'meeting' => $meeting,
            'contentHtml' => $meeting->isE2eEncrypted() ? '' : $renderer->render($meeting->content),
            'encryption' => $meeting->e2eEncryptionPayload(),
            'signatures' => $signatures,
            'approverName' => $meeting->approver?->name
                ?? $meeting->approvedBy?->name
                ?? config('app.default_approver_name'),
            'can' => [
                'update' => $canManage,
                'finalize' => $user->can('finalize', $meeting),
                'generateAi' => $canManage
                    && $user->hasPermission(Permission::MeetingsAi->value)
                    && ! $meeting->isE2eEncrypted()
                    && ($meeting->confidentiality !== Confidentiality::Secret || config('ai.allow_secret')),
                'manage' => $canManage,
                'share' => $user->can('share', $meeting),
                'delete' => $user->can('delete', $meeting),
                'pushTracko' => $user->can('pushToTracko', $meeting),
                'signCreator' => $user->can('signCreator', $meeting),
                'signApprover' => $user->can('signApprover', $meeting),
                'changeConfidentiality' => $user->can('changeConfidentiality', $meeting),
                'lock' => $user->can('lock', $meeting),
                'unlock' => $user->can('unlock', $meeting),
                'requestEdit' => $user->can('requestEdit', $meeting),
                'reviewEditRequests' => $canReviewEditRequests,
            ],
            'editRequest' => $editRequest,
            'editRequests' => $editRequests,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'job_title', 'role']),
            'divisions' => $this->availableDivisions($user),
            'topics' => Topic::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(Request $request, Meeting $meeting): Response
    {
        $this->authorize('update', $meeting);

        $meeting->load(['division:id,name,head_id', 'division.head:id,name', 'approvedBy:id,name', 'approver:id,name', 'participants.user:id,name', 'tags', 'signatures']);

        $signatures = $this->signaturePayload($meeting);
        $meeting->makeHidden('signatures');

        $tokens = app(CollabTokenService::class);
        $collabAvailable = ! $meeting->isE2eEncrypted() && app(CollabAvailability::class)->isAvailable();

        return Inertia::render('Meetings/Edit', [
            'meeting' => $meeting,
            'encryption' => $meeting->e2eEncryptionPayload(),
            'signatures' => $signatures,
            'can' => [
                'changeConfidentiality' => $request->user()->can('changeConfidentiality', $meeting),
                'changeEncryptionPassword' => $request->user()->can('changeEncryptionPassword', $meeting),
            ],
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'job_title', 'role']),
            'divisions' => Division::query()->with('branch:id,name')->orderBy('name')->get(['id', 'name', 'branch_id']),
            'topics' => Topic::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'collab' => $collabAvailable ? [
                'url' => config('collab.url'),
                'document' => "meeting-{$meeting->id}",
                'token' => $tokens->issue($meeting, $request->user(), true),
                'user' => $request->user()->name,
            ] : null,
            'creatorName' => $meeting->creator?->name ?? $request->user()->name,
            'approverName' => $meeting->approver?->name
                ?? $meeting->approvedBy?->name
                ?? config('app.default_approver_name'),
        ]);
    }

    public function autosave(
        Request $request,
        Meeting $meeting,
        MeetingContentParser $parser,
        MeetingTagSynchronizer $tagger,
        TipTapContentSanitizer $sanitizer,
        AuditLogger $audit,
        E2ePayloadValidator $e2e,
    ): JsonResponse {
        $this->authorize('update', $meeting);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'nomor_notulensi' => ['sometimes', 'nullable', 'string', 'max:255'],
            'editor_mode' => ['sometimes', Rule::in(['docs', 'sheet'])],
            'agenda' => ['nullable', 'string'],
            'notetaker_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'confidentiality' => ['sometimes', Rule::enum(Confidentiality::class)],
            'priority' => ['sometimes', Rule::enum(DocumentPriority::class)],
            'content' => ['nullable', 'array'],
        ]);

        $notetakerName = array_key_exists('notetaker_name', $validated)
            ? (filled($validated['notetaker_name']) ? trim($validated['notetaker_name']) : null)
            : $meeting->notetaker_name;

        $incoming = $validated['content'] ?? null;
        $isE2e = $meeting->isE2eEncrypted();

        if ($isE2e) {
            if ($incoming !== null) {
                $e2e->assertWrapper($incoming);
                $content = $incoming;
            } else {
                $content = $meeting->content;
            }

            $contentText = null;
        } else {
            $e2e->assertNotWrapper($incoming);
            $content = $sanitizer->sanitize($incoming ?? $meeting->content);
            $contentText = $parser->parse($content)['text'];
        }

        $nomor = trim((string) ($validated['nomor_notulensi'] ?? $meeting->nomor_notulensi));

        if ($nomor === '') {
            $nomor = app(MeetingNumberGenerator::class)->generate($meeting->division, $meeting->scheduled_at);
        }

        $confidentiality = $this->resolveConfidentiality($request, $meeting, $validated['confidentiality'] ?? null);

        if ($confidentiality['changed'] && ! $confidentiality['allowed']) {
            // Autosave berjalan di latar belakang. Jangan gagalkan penyimpanan isi
            // hanya karena perubahan kerahasiaan tidak diizinkan; pertahankan nilai lama.
            $confidentiality['value'] = $confidentiality['from'];
            $confidentiality['changed'] = false;
        }

        $meeting->update([
            'title' => $validated['title'] ?? $meeting->title,
            'nomor_notulensi' => $nomor,
            'editor_mode' => $validated['editor_mode'] ?? $meeting->editor_mode ?? 'docs',
            'agenda' => $validated['agenda'] ?? $meeting->agenda,
            'notetaker_name' => $notetakerName,
            'confidentiality' => $confidentiality['value'],
            'priority' => $validated['priority'] ?? $meeting->priority,
            'content' => $content,
            'content_text' => $contentText,
            'content_updated_at' => now(),
        ]);

        if ($confidentiality['changed']) {
            $audit->log(
                'meeting.confidentiality_changed',
                $meeting,
                'Mengubah tingkat kerahasiaan',
                ['from' => $confidentiality['from'], 'to' => $confidentiality['value']],
                $meeting->id,
            );
        }

        if (! $isE2e) {
            $tagger->sync($meeting, $content, $request->user()->id);
        }

        return response()->json([
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    public function update(
        Request $request,
        Meeting $meeting,
        MeetingContentParser $parser,
        MeetingTagSynchronizer $tagger,
        AuditLogger $audit,
        TipTapContentSanitizer $sanitizer,
        E2ePayloadValidator $e2e,
    ): RedirectResponse {
        $this->authorize('update', $meeting);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'nomor_notulensi' => ['nullable', 'string', 'max:255'],
            'editor_mode' => ['nullable', Rule::in(['docs', 'sheet'])],
            'agenda' => ['nullable', 'string'],
            'notetaker_name' => ['nullable', 'string', 'max:255'],
            'confidentiality' => ['required', Rule::enum(Confidentiality::class)],
            'priority' => ['nullable', Rule::enum(DocumentPriority::class)],
            'content' => ['nullable', 'array'],
        ]);

        $notetakerName = array_key_exists('notetaker_name', $validated)
            ? (filled($validated['notetaker_name']) ? trim($validated['notetaker_name']) : null)
            : $meeting->notetaker_name;

        $incoming = $validated['content'] ?? null;
        $isE2e = $meeting->isE2eEncrypted();

        if ($isE2e) {
            if ($incoming !== null) {
                $e2e->assertWrapper($incoming);
                $content = $incoming;
            } else {
                $content = $meeting->content;
            }

            $contentText = null;
        } else {
            $e2e->assertNotWrapper($incoming);
            $content = $sanitizer->sanitize($incoming ?? $meeting->content);
            $contentText = $parser->parse($content)['text'];
        }

        $nomor = trim((string) ($validated['nomor_notulensi'] ?? ''))
            ?: $meeting->nomor_notulensi
            ?: app(MeetingNumberGenerator::class)->generate($meeting->division, $meeting->scheduled_at);

        $confidentiality = $this->resolveConfidentiality($request, $meeting, $validated['confidentiality']);

        if ($confidentiality['changed'] && ! $confidentiality['allowed']) {
            throw ValidationException::withMessages([
                'confidentiality' => 'Hanya pembuat notulen atau admin yang dapat mengubah tingkat kerahasiaan.',
            ]);
        }

        $meeting->update([
            ...collect($validated)->except(['notetaker_name', 'content'])->all(),
            'notetaker_name' => $notetakerName,
            'nomor_notulensi' => $nomor,
            'editor_mode' => $validated['editor_mode'] ?? $meeting->editor_mode ?? 'docs',
            'confidentiality' => $confidentiality['value'],
            'content' => $content,
            'content_text' => $contentText,
            'content_updated_at' => now(),
        ]);

        if (! $isE2e) {
            $tagger->sync($meeting, $content, $request->user()->id);
        }

        if ($meeting->isFinal()) {
            app(MeetingVersionService::class)->snapshot($meeting, 'admin_edit', $request->user()->id);
        }

        if ($confidentiality['changed']) {
            $audit->log(
                'meeting.confidentiality_changed',
                $meeting,
                'Mengubah tingkat kerahasiaan',
                ['from' => $confidentiality['from'], 'to' => $confidentiality['value']],
                $meeting->id,
            );
        }

        $audit->log('meeting.updated', $meeting, 'Memperbarui isi notulen', meetingId: $meeting->id);

        return redirect()->route('meetings.show', $meeting)
            ->with('success', 'Perubahan notulen disimpan.');
    }

    public function destroy(Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $meeting);

        $meeting->loadCount(['participants', 'decisions', 'actionItems', 'attachments']);

        $snapshot = [
            'meeting_title' => $meeting->title,
            'document_type' => $meeting->document_type?->value,
            'status' => $meeting->status?->value,
            'confidentiality' => $meeting->confidentiality?->value,
            'created_by' => $meeting->created_by,
            'division_id' => $meeting->division_id,
            'participants' => $meeting->participants_count,
            'decisions' => $meeting->decisions_count,
            'action_items' => $meeting->action_items_count,
            'attachments' => $meeting->attachments_count,
            'deleted_at' => now()->toIso8601String(),
        ];

        DB::transaction(function () use ($meeting, $audit, $snapshot) {
            $audit->log(
                'meeting.deleted',
                $meeting,
                'Menghapus dokumen: '.$meeting->title,
                $snapshot,
                $meeting->id,
            );

            $meeting->delete();
        });

        return redirect()->route('meetings.index')
            ->with('success', 'Dokumen dihapus dan tercatat di log sistem.');
    }

    public function finalize(
        Request $request,
        Meeting $meeting,
        AuditLogger $audit,
        MeetingVersionService $versions,
        MeetingRecipientResolver $recipients,
    ): RedirectResponse {
        $this->authorize('finalize', $meeting);

        if ($meeting->isFinal() || $meeting->isLocked()) {
            throw ValidationException::withMessages([
                'meeting' => 'Notulen ini sudah difinalkan atau dikunci.',
            ]);
        }

        $validated = $request->validate([
            'approver_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $approverId = $validated['approver_id'] ?? null;

        if ($approverId) {
            $approver = User::query()->find($approverId);

            if (
                ! $approver
                || ! $approver->is_active
                || ! Meeting::query()->visibleTo($approver)->whereKey($meeting->id)->exists()
            ) {
                throw ValidationException::withMessages([
                    'approver_id' => 'Approver yang dipilih tidak memiliki akses ke notulen ini.',
                ]);
            }

            if ($approverId === $request->user()->id) {
                throw ValidationException::withMessages([
                    'approver_id' => 'Approver harus berbeda dari user yang memfinalkan notulen.',
                ]);
            }
        }

        $meeting->loadMissing('actionItems');

        $incomplete = $meeting->actionItems->filter(
            fn ($item) => (blank($item->pic_id) && blank($item->pic_name)) || blank($item->due_date)
        );

        if ($incomplete->isNotEmpty()) {
            throw ValidationException::withMessages([
                'meeting' => 'Lengkapi PIC dan tenggat untuk '.$incomplete->count().' action item sebelum finalisasi.',
            ]);
        }

        DB::transaction(function () use ($request, $meeting, $audit, $versions, $approverId) {
            $meeting->update([
                'status' => 'final',
                'finalized_at' => now(),
                'approved_by' => $request->user()->id,
                'approver_id' => $approverId,
            ]);

            $versions->snapshot($meeting, 'finalized', $request->user()->id);

            $audit->log('meeting.finalized', $meeting, 'Memfinalkan notulen', meetingId: $meeting->id);
        });

        $meeting->refresh()->loadMissing('actionItems');

        $recipients->resolve($meeting, $request->user())->each(function (User $user) use ($meeting) {
            $tasks = $meeting->actionItems
                ->where('pic_id', $user->id)
                ->map(fn ($item) => [
                    'title' => $item->titleFor($user),
                    'due_date' => $item->due_date?->format('d M Y'),
                ])
                ->values()
                ->all();

            $user->notify(new MeetingFinalizedNotification($meeting, $tasks));
        });

        return redirect()->route('meetings.show', $meeting)
            ->with('success', 'Notulen difinalkan, versi dikunci, dan notifikasi dikirim.');
    }

    public function lock(Request $request, Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('lock', $meeting);

        if (! $meeting->isFinal()) {
            throw ValidationException::withMessages(['meeting' => 'Hanya notulen final yang dapat dikunci.']);
        }

        $meeting->update(['status' => 'locked']);
        $audit->log('meeting.locked', $meeting, 'Mengunci notulen', meetingId: $meeting->id);

        return back()->with('success', 'Notulen dikunci.');
    }

    public function unlock(Request $request, Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('unlock', $meeting);

        if (! $meeting->isLocked()) {
            throw ValidationException::withMessages(['meeting' => 'Notulen tidak dalam status terkunci.']);
        }

        $meeting->update(['status' => 'final']);
        $audit->log('meeting.unlocked', $meeting, 'Membuka kunci notulen', meetingId: $meeting->id);

        return back()->with('success', 'Kunci notulen dibuka.');
    }

    public function restoreVersion(
        Request $request,
        Meeting $meeting,
        MeetingVersion $version,
        MeetingTagSynchronizer $tagger,
        AuditLogger $audit,
        E2ePayloadValidator $e2e,
    ): RedirectResponse {
        $this->authorize('update', $meeting);

        abort_unless($version->meeting_id === $meeting->id, 404);

        $isE2e = $meeting->isE2eEncrypted();

        if ($isE2e) {
            $e2e->assertWrapper($version->content);
            $contentText = null;
        } else {
            $e2e->assertNotWrapper($version->content);
            $contentText = $version->content_text;
        }

        $meeting->update([
            'content' => $version->content,
            'content_text' => $contentText,
            'content_updated_at' => now(),
        ]);

        if (! $isE2e) {
            $tagger->sync($meeting, $version->content, $request->user()->id);
        }

        app(MeetingVersionService::class)->snapshot($meeting, 'restore_v'.$version->version, $request->user()->id);

        $audit->log('meeting.version_restored', $meeting, "Memulihkan versi {$version->version}", meetingId: $meeting->id);

        return back()->with('success', "Versi {$version->version} dipulihkan.");
    }

    private function applyMeetingScope(Builder $query, string $scope, User $user): Builder
    {
        return match ($scope) {
            'mine' => $query->where('created_by', $user->id),
            'involved' => $query
                ->where('created_by', '!=', $user->id)
                ->where(function (Builder $query) use ($user) {
                    $query->where('approver_id', $user->id)
                        ->orWhereHas('participants', fn (Builder $participant) => $participant->where('user_id', $user->id))
                        ->orWhereHas('admins', fn (Builder $admin) => $admin->where('user_id', $user->id))
                        ->orWhereHas('tags', fn (Builder $tag) => $tag
                            ->where('type', 'person')
                            ->where('target_id', $user->id))
                        ->orWhereHas('actionItems', fn (Builder $item) => $item->where('pic_id', $user->id));
                }),
            default => $query,
        };
    }

    /**
     * @return Collection<int, Division>
     */
    private function availableDivisions(User $user)
    {
        $query = Division::query()->orderBy('name');

        if ($user->isManager() && ! $user->isAdmin()) {
            $query->whereIn('id', $user->managedDivisionIds());
        } elseif ($user->isKepalaCabang() && ! $user->isAdmin()) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($user->isSpv() && ! $user->isAdmin()) {
            $query->whereKey($user->division_id);
        }

        return $query->with('branch:id,name')->get(['id', 'name', 'branch_id']);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function assertMeetingDivisionScope(User $user, array &$validated): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $divisionId = $validated['division_id'] ?? null;

        if ($user->isKepalaCabang()) {
            if ($divisionId === null) {
                $validated['division_id'] = $user->division_id;

                return;
            }

            $allowed = Division::query()
                ->whereKey($divisionId)
                ->where('branch_id', $user->branch_id)
                ->exists();

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'division_id' => 'Anda hanya dapat membuat dokumen untuk divisi di cabang Anda.',
                ]);
            }

            return;
        }

        if ($user->isSpv()) {
            if ($divisionId === null) {
                $validated['division_id'] = $user->division_id;

                return;
            }

            if ((int) $divisionId !== (int) $user->division_id) {
                throw ValidationException::withMessages([
                    'division_id' => 'Anda hanya dapat membuat dokumen untuk divisi Anda sendiri.',
                ]);
            }

            return;
        }

        if (! $user->isManager()) {
            return;
        }

        $managed = $user->managedDivisionIds();

        if ($divisionId === null) {
            $validated['division_id'] = $managed[0] ?? null;

            return;
        }

        if (! $user->managesDivision((int) $divisionId)) {
            throw ValidationException::withMessages([
                'division_id' => 'Anda hanya dapat membuat notulen untuk divisi yang Anda kelola.',
            ]);
        }
    }

    /**
     * @return array{value: string, from: string, changed: bool, allowed: bool}
     */
    private function resolveConfidentiality(Request $request, Meeting $meeting, ?string $requested): array
    {
        $current = $meeting->confidentiality->value;
        $value = $requested ?? $current;
        $changed = $value !== $current;

        return [
            'value' => $value,
            'from' => $current,
            'changed' => $changed,
            'allowed' => ! $changed || $request->user()->can('changeConfidentiality', $meeting),
        ];
    }

    /**
     * @return array<string, array{role: string, name: string|null, url: string, signed_at: string|null}>
     */
    private function signaturePayload(Meeting $meeting): array
    {
        $meeting->loadMissing('signatures');

        return $meeting->signatures
            ->mapWithKeys(fn ($signature) => [
                $signature->role => [
                    'role' => $signature->role,
                    'name' => $signature->name,
                    'url' => route('meeting-signatures.show', $signature),
                    'signed_at' => $signature->signed_at?->toIso8601String(),
                ],
            ])
            ->all();
    }
}
