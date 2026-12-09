<?php

namespace App\Http\Controllers;

use App\Enums\ActionItemFeedbackStatus;
use App\Enums\ActionItemPriority;
use App\Enums\ActionItemStatus;
use App\Enums\Confidentiality;
use App\Enums\Permission;
use App\Models\ActionItem;
use App\Models\ActionItemFeedback;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\ActionItemAssignedNotification;
use App\Notifications\ActionItemResponseNotification;
use App\Services\AuditLogger;
use App\Services\Notifications\MeetingRecipientResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActionItemController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->only(['scope', 'search', 'status', 'priority', 'pic', 'division', 'overdue', 'owner']);
        $scope = in_array($filters['scope'] ?? null, ['mine', 'all'], true) ? $filters['scope'] : 'all';
        $filters['scope'] = $scope;

        $base = ActionItem::query()->visibleTo($user);
        $scoped = (clone $base)->when($scope === 'mine', fn ($query) => $query->where('pic_id', $user->id));

        $items = (clone $scoped)
            ->filter($filters)
            ->with(['meeting:id,title,scheduled_at,confidentiality', 'pic:id,name,job_title,role', 'division:id,name', 'feedback.user:id,name', 'statusChangedBy:id,name'])
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->paginate(20)
            ->withQueryString();

        $items->through(function (ActionItem $item) use ($user) {
            if (! $item->isContentVisibleTo($user)) {
                $item->makeHidden('feedback');
            }

            return $item;
        });

        $done = ActionItemStatus::Done->value;
        $cancelled = ActionItemStatus::Cancelled->value;
        $stats = (clone $scoped)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE status NOT IN (?, ?)) AS open', [$done, $cancelled])
            ->selectRaw('COUNT(*) FILTER (WHERE status NOT IN (?, ?) AND due_date < ?) AS overdue', [$done, $cancelled, today()->toDateString()])
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS done', [$done])
            ->first();

        $scopeCounts = [
            'mine' => (clone $base)->where('pic_id', $user->id)->count(),
            'all' => (clone $base)->count(),
            'unlinked' => (clone $base)->whereNull('pic_id')->whereNotNull('pic_name')->count(),
        ];

        return Inertia::render('ActionItems/Index', [
            'items' => $items,
            'filters' => $filters,
            'stats' => [
                'total' => (int) ($stats?->total ?? 0),
                'open' => (int) ($stats?->open ?? 0),
                'overdue' => (int) ($stats?->overdue ?? 0),
                'done' => (int) ($stats?->done ?? 0),
            ],
            'scopeCounts' => $scopeCounts,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'job_title', 'role']),
            'divisions' => Division::query()->orderBy('name')->get(['id', 'name']),
            'canUpdate' => $user->hasPermission(Permission::ActionItemsManage->value),
        ]);
    }

    public function store(Request $request, Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $meeting);
        abort_unless($request->user()->hasPermission(Permission::ActionItemsManage->value), 403);

        $meeting->loadMissing('division.branch');
        abort_if($meeting->division?->branch !== null && ! $meeting->division->branch->is_active, 403, 'Cabang nonaktif tidak dapat menambah tugas baru.');

        $validated = $this->validatePayload($request);
        $this->assertDivisionScope($request->user(), $validated, $meeting);
        $this->assertPicCanViewMeeting($validated['pic_id'] ?? null, $meeting, $request->user());
        $status = ActionItemStatus::from($validated['status'] ?? ActionItemStatus::New->value);
        $responseHours = (int) ($validated['response_hours'] ?? 24);

        $encrypt = (bool) ($validated['encrypt'] ?? false);
        unset($validated['encrypt']);

        $content = [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($encrypt) {
            $validated['title'] = null;
            $validated['description'] = null;
            $validated['notes'] = null;
            $validated['is_encrypted'] = true;
            $validated['encrypted_payload'] = Crypt::encryptString(json_encode($content, JSON_THROW_ON_ERROR));
        } else {
            $validated['is_encrypted'] = false;
        }

        $validated['created_by'] = $request->user()->id;

        $item = $meeting->actionItems()->create([
            ...$validated,
            'status' => $status,
            'priority' => ActionItemPriority::from($validated['priority'] ?? ActionItemPriority::Medium->value),
            'response_hours' => $responseHours,
            'response_due_at' => $status === ActionItemStatus::InProgress ? now()->addHours($responseHours) : null,
            'completed_at' => $status === ActionItemStatus::Done ? now() : null,
            'source' => 'manual',
            'ai_confirmed' => true,
        ]);

        $audit->log('action_item.created', $item, 'Menambahkan action item', meetingId: $meeting->id);
        $this->notifyAssignee($item);

        return back()->with('success', 'Action item ditambahkan.');
    }

    public function update(Request $request, ActionItem $actionItem, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $actionItem->meeting);
        abort_unless($request->user()->hasPermission(Permission::ActionItemsManage->value), 403);

        $wasEncrypted = $actionItem->is_encrypted;

        if ($wasEncrypted && ! $actionItem->isContentVisibleTo($request->user())) {
            abort(403, 'Tugas terenkripsi hanya dapat diubah oleh PIC, pembuat, atau admin.');
        }

        $previousPic = $actionItem->pic_id;
        $validated = $this->validatePayload($request);
        $encrypt = (bool) ($validated['encrypt'] ?? $wasEncrypted);
        unset($validated['encrypt']);

        $content = [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        if ($encrypt) {
            $validated['title'] = null;
            $validated['description'] = null;
            $validated['notes'] = null;
            $validated['is_encrypted'] = true;
            $validated['encrypted_payload'] = Crypt::encryptString(json_encode($content, JSON_THROW_ON_ERROR));

            if ($actionItem->created_by === null) {
                $validated['created_by'] = $request->user()->id;
            }
        } elseif ($wasEncrypted) {
            $validated['is_encrypted'] = false;
            $validated['encrypted_payload'] = null;
        }

        $this->assertDivisionScope($request->user(), $validated, $actionItem->meeting);
        $this->assertPicCanViewMeeting($validated['pic_id'] ?? null, $actionItem->meeting, $request->user());
        $status = isset($validated['status'])
            ? ActionItemStatus::from($validated['status'])
            : $actionItem->status;
        $responseHours = (int) ($validated['response_hours'] ?? $actionItem->response_hours ?? 24);

        $dueDateChanged = array_key_exists('due_date', $validated)
            && (string) ($validated['due_date'] ?? '') !== (string) ($actionItem->due_date?->toDateString() ?? '');

        $attributes = [
            ...$validated,
            'response_hours' => $responseHours,
            'completed_at' => $status === ActionItemStatus::Done ? ($actionItem->completed_at ?? now()) : null,
        ];

        if ($status === ActionItemStatus::InProgress && $actionItem->response_due_at === null) {
            $attributes['response_due_at'] = now()->addHours($responseHours);
        }

        if ($dueDateChanged) {
            $attributes['reminder_h3_sent_at'] = null;
            $attributes['reminder_h1_sent_at'] = null;
            $attributes['overdue_notified_at'] = null;
        }

        $actionItem->update($attributes);

        $audit->log('action_item.updated', $actionItem, 'Memperbarui action item', meetingId: $actionItem->meeting_id);

        if ($actionItem->pic_id && $actionItem->pic_id !== $previousPic) {
            $this->notifyAssignee($actionItem);
        }

        return back()->with('success', 'Action item diperbarui.');
    }

    public function linkPic(Request $request, ActionItem $actionItem, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $actionItem->meeting);
        abort_unless($request->user()->hasPermission(Permission::ActionItemsManage->value), 403);

        if ($actionItem->is_encrypted && ! $actionItem->isContentVisibleTo($request->user())) {
            abort(403, 'Tugas terenkripsi hanya dapat diubah oleh PIC, pembuat, atau admin.');
        }

        $validated = $request->validate([
            'pic_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $actionItem->loadMissing('meeting');
        $this->assertPicCanViewMeeting((int) $validated['pic_id'], $actionItem->meeting, $request->user());

        $pic = User::query()
            ->whereKey($validated['pic_id'])
            ->where('is_active', true)
            ->firstOrFail();

        $previousPic = $actionItem->pic_id;

        $actionItem->update([
            'pic_id' => $pic->id,
            'pic_name' => $pic->name,
        ]);

        if ($actionItem->pic_id !== $previousPic) {
            $this->notifyAssignee($actionItem);
        }

        $audit->log(
            'action_item.pic_linked',
            $actionItem,
            'Menautkan PIC ke akun pengguna',
            ['pic_id' => $pic->id],
            $actionItem->meeting_id,
        );

        return back()->with('success', 'PIC berhasil ditautkan ke akun pengguna.');
    }

    public function destroy(Request $request, ActionItem $actionItem, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $actionItem->meeting);
        abort_unless($request->user()->hasPermission(Permission::ActionItemsManage->value), 403);

        if ($actionItem->is_encrypted && ! $actionItem->isContentVisibleTo($request->user())) {
            abort(403, 'Tugas terenkripsi hanya dapat dihapus oleh PIC, pembuat, atau admin.');
        }

        $meetingId = $actionItem->meeting_id;
        $actionItem->delete();

        $audit->log('action_item.deleted', null, 'Menghapus action item', meetingId: $meetingId);

        return back()->with('success', 'Action item dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'pic_id' => ['nullable', 'exists:users,id'],
            'pic_name' => ['nullable', 'string', 'max:255'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'due_date' => ['nullable', 'date'],
            'response_hours' => ['nullable', 'integer', 'in:1,4,24,48'],
            'status' => ['nullable', Rule::enum(ActionItemStatus::class)],
            'priority' => ['sometimes', Rule::enum(ActionItemPriority::class)],
            'notes' => ['nullable', 'string'],
            'encrypt' => ['sometimes', 'boolean'],
        ]);
    }

    private function assertPicCanViewMeeting(?int $picId, Meeting $meeting, User $actor): void
    {
        if (! $picId) {
            return;
        }

        $pic = User::query()->find($picId);

        if (! $pic || ! $actor->canAssignTaskTo($pic)) {
            throw ValidationException::withMessages([
                'pic_id' => 'PIC yang dipilih berada di luar cakupan penugasan Anda.',
            ]);
        }

        if ($actor->isSuperAdmin() && $meeting->confidentiality !== Confidentiality::Secret) {
            return;
        }

        if (! Meeting::query()->visibleTo($pic)->whereKey($meeting->id)->exists()) {
            throw ValidationException::withMessages([
                'pic_id' => 'PIC yang dipilih tidak memiliki akses ke notulen ini.',
            ]);
        }
    }

    /**
     * Manajer hanya boleh menautkan tugas ke divisi yang ia kelola.
     *
     * @param  array<string, mixed>  $validated
     */
    private function assertDivisionScope(User $actor, array &$validated, Meeting $meeting): void
    {
        if ($actor->isKepalaCabang()) {
            $divisionId = $validated['division_id'] ?? null;

            if ($divisionId === null) {
                if ($meeting->division_id !== null) {
                    $validated['division_id'] = $meeting->division_id;
                }

                return;
            }

            $allowed = Division::query()
                ->whereKey($divisionId)
                ->where('branch_id', $actor->branch_id)
                ->exists();

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'division_id' => 'Divisi tugas berada di luar cabang Anda.',
                ]);
            }

            return;
        }

        if ($actor->isSpv()) {
            $divisionId = $validated['division_id'] ?? null;

            if ($divisionId === null) {
                $validated['division_id'] = $actor->division_id;

                return;
            }

            if ((int) $divisionId !== (int) $actor->division_id) {
                throw ValidationException::withMessages([
                    'division_id' => 'Divisi tugas harus divisi Anda sendiri.',
                ]);
            }

            return;
        }

        if (! $actor->isManager()) {
            return;
        }

        $divisionId = $validated['division_id'] ?? null;

        if ($divisionId === null) {
            if ($meeting->division_id !== null && $actor->managesDivision($meeting->division_id)) {
                $validated['division_id'] = $meeting->division_id;
            }

            return;
        }

        if (! $actor->managesDivision((int) $divisionId)) {
            throw ValidationException::withMessages([
                'division_id' => 'Divisi tugas berada di luar cakupan divisi yang Anda kelola.',
            ]);
        }
    }

    private function canManageActionItem(User $user, ActionItem $actionItem): bool
    {
        if (! $user->hasPermission(Permission::ActionItemsManage->value)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            $divisionId = $actionItem->division_id ?? $actionItem->meeting?->division_id;

            return $divisionId !== null && $user->managesDivision($divisionId);
        }

        return $user->canWriteMinutes();
    }

    private function notifyAssignee(ActionItem $actionItem): void
    {
        if (! $actionItem->pic_id) {
            return;
        }

        $actionItem->loadMissing('meeting', 'pic');

        $actionItem->pic?->notify(new ActionItemAssignedNotification($actionItem));
    }

    public function updateStatus(
        Request $request,
        ActionItem $actionItem,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('view', $actionItem->meeting);

        if ($actionItem->is_encrypted && ! $actionItem->isContentVisibleTo($request->user())) {
            abort(403, 'Tugas terenkripsi hanya dapat diperbarui oleh PIC, pembuat, atau admin.');
        }

        $validated = $request->validate([
            'status' => ['required', Rule::enum(ActionItemStatus::class)],
            'response_hours' => ['nullable', 'integer', 'in:1,4,24,48'],
        ]);

        $status = ActionItemStatus::from($validated['status']);
        $isMine = $actionItem->pic_id === $request->user()->id;
        $actionItem->loadMissing('meeting');

        abort_unless($this->canManageActionItem($request->user(), $actionItem) || $isMine, 403);

        $responseHours = (int) ($validated['response_hours'] ?? $actionItem->response_hours ?? 24);

        $attributes = [
            'status' => $status,
            'response_hours' => $responseHours,
            'completed_at' => $status === ActionItemStatus::Done ? now() : null,
        ];

        if ($status === ActionItemStatus::InProgress && $actionItem->response_due_at === null) {
            $attributes['response_due_at'] = now()->addHours($responseHours);
        }

        if ($isMine && ! $actionItem->first_responded_at) {
            $attributes['first_responded_at'] = now();
        }

        $actionItem->update($attributes);

        $audit->log(
            'action_item.status_updated',
            $actionItem,
            "Status tugas diubah menjadi {$status->label()}",
            ['status' => $status->value],
            $actionItem->meeting_id,
        );

        return back()->with('success', 'Status action item diperbarui.');
    }

    public function storeFeedback(
        Request $request,
        ActionItem $actionItem,
        AuditLogger $audit,
        MeetingRecipientResolver $recipients,
    ): RedirectResponse {
        $this->authorize('view', $actionItem->meeting);

        if ($actionItem->is_encrypted && ! $actionItem->isContentVisibleTo($request->user())) {
            abort(403, 'Tugas terenkripsi hanya dapat direspons oleh PIC, pembuat, atau admin.');
        }

        $isMine = $actionItem->pic_id === $request->user()->id;
        $actionItem->loadMissing('meeting');

        abort_unless($this->canManageActionItem($request->user(), $actionItem) || $isMine, 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'response_status' => ['required', Rule::enum(ActionItemFeedbackStatus::class)],
            'status' => ['nullable', Rule::enum(ActionItemStatus::class)],
            'response_hours' => ['nullable', 'integer', 'in:1,4,24,48'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:5120'],
        ]);

        $photoPath = $request->hasFile('photo')
            ? $request->file('photo')->store("action-item-feedback/{$actionItem->id}", 'local')
            : null;

        $feedback = $actionItem->feedback()->create([
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
            'response_status' => ActionItemFeedbackStatus::from($validated['response_status']),
            'photo_path' => $photoPath,
            'photo_original_name' => $request->hasFile('photo') ? $request->file('photo')->getClientOriginalName() : null,
        ]);

        $status = isset($validated['status'])
            ? ActionItemStatus::from($validated['status'])
            : $actionItem->status;
        $responseHours = (int) ($validated['response_hours'] ?? $actionItem->response_hours ?? 24);

        $attributes = ['response_hours' => $responseHours];

        if (isset($validated['status'])) {
            $attributes['status'] = $status;
            $attributes['completed_at'] = $status === ActionItemStatus::Done ? ($actionItem->completed_at ?? now()) : null;
        }

        if ($status === ActionItemStatus::InProgress && $actionItem->response_due_at === null) {
            $attributes['response_due_at'] = now()->addHours($responseHours);
        }

        $actionItem->update($attributes);

        if ($isMine && ! $actionItem->first_responded_at) {
            $actionItem->update(['first_responded_at' => now()]);
        }

        $actionItem->loadMissing(['meeting', 'pic', 'creator']);

        if ($actionItem->is_encrypted) {
            $recipientUsers = collect([$actionItem->pic, $actionItem->creator])
                ->filter()
                ->unique('id');
        } else {
            $recipientUsers = $recipients->resolve($actionItem->meeting, $request->user());

            if (
                $actionItem->pic
                && $actionItem->pic->id !== $request->user()->id
                && Meeting::query()->visibleTo($actionItem->pic)->whereKey($actionItem->meeting_id)->exists()
            ) {
                $recipientUsers = $recipientUsers->push($actionItem->pic);
            }
        }

        $recipientUsers
            ->unique('id')
            ->reject(fn (User $user) => $user->is($request->user()))
            ->each(fn (User $user) => $user->notify(new ActionItemResponseNotification($actionItem, $feedback, $request->user())));

        $audit->log(
            'action_item.feedback_created',
            $actionItem,
            'Menambahkan respons pada action item',
            meetingId: $actionItem->meeting_id,
        );

        return back()->with('success', 'Respons berhasil ditambahkan.');
    }

    public function feedbackPhoto(ActionItem $actionItem, ActionItemFeedback $feedback): StreamedResponse
    {
        $this->authorize('view', $actionItem->meeting);

        abort_unless($feedback->action_item_id === $actionItem->id, 404);
        abort_unless(
            $feedback->photo_path
            && (Storage::disk('local')->exists($feedback->photo_path) || Storage::disk('public')->exists($feedback->photo_path)),
            404,
        );

        $disk = Storage::disk('local')->exists($feedback->photo_path) ? 'local' : 'public';

        return Storage::disk($disk)->response($feedback->photo_path);
    }
}
