<?php

namespace App\Http\Controllers;

use App\Enums\AiSummaryStatus;
use App\Enums\Confidentiality;
use App\Enums\Permission;
use App\Jobs\GenerateMeetingSummary;
use App\Models\AiSummary;
use App\Models\Meeting;
use App\Services\Ai\AiSummaryApplier;
use App\Services\Ai\AiSummaryEditingService;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MeetingAiController extends Controller
{
    public function generate(Request $request, Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $meeting);
        abort_unless($request->user()->hasPermission(Permission::MeetingsAi->value), 403);

        abort_if($meeting->isE2eEncrypted(), 403, 'Fitur AI tidak tersedia untuk dokumen terenkripsi.');

        $validated = $request->validate([
            'model_tier' => ['nullable', Rule::in(['auto', 'expert'])],
        ]);

        $tier = $validated['model_tier'] ?? 'auto';

        if ($meeting->confidentiality === Confidentiality::Secret) {
            if (! config('ai.allow_secret')) {
                throw ValidationException::withMessages([
                    'meeting' => 'AI dinonaktifkan untuk notulen rahasia. Tulis ringkasan secara manual.',
                ]);
            }

            if (! $request->boolean('ai_consent')) {
                throw ValidationException::withMessages([
                    'ai_consent' => 'Notulen rahasia memerlukan persetujuan eksplisit sebelum diproses AI.',
                ]);
            }
        }

        if (blank($meeting->content_text) && filled($meeting->content)) {
            $meeting->update(['content_text' => Meeting::contentToText($meeting->content)]);
        }

        if (blank($meeting->content_text)) {
            throw ValidationException::withMessages([
                'meeting' => 'Isi notulen masih kosong. Tulis pembahasan terlebih dahulu.',
            ]);
        }

        $this->failStaleSummaries($meeting);

        $dailyLimit = (int) config('ai.daily_generations', 20);

        if ($dailyLimit > 0) {
            $usedToday = AiSummary::query()
                ->where('generated_by', $request->user()->id)
                ->where('created_at', '>=', now()->startOfDay())
                ->count();

            if ($usedToday >= $dailyLimit) {
                throw ValidationException::withMessages([
                    'meeting' => "Kuota resume AI harian habis ({$usedToday}/{$dailyLimit}). Coba lagi besok atau minta admin menaikkan AI_DAILY_GENERATIONS.",
                ]);
            }
        }

        $summary = DB::transaction(function () use ($meeting, $request) {
            Meeting::query()->lockForUpdate()->findOrFail($meeting->id);

            $pending = $meeting->summaries()
                ->whereIn('generation_status', ['queued', 'processing'])
                ->exists();

            if ($pending) {
                return null;
            }

            $version = (int) $meeting->summaries()->max('version') + 1;

            return $meeting->summaries()->create([
                'scope' => 'meeting',
                'content' => [],
                'version' => $version,
                'status' => AiSummaryStatus::Draft,
                'generation_status' => 'queued',
                'language' => 'id',
                'generated_by' => $request->user()->id,
            ]);
        });

        if (! $summary) {
            return back()->with('error', 'Resume AI masih diproses. Tunggu hingga selesai.');
        }

        $audit->log('ai_summary.requested', $summary, 'Meminta resume AI', [
            'tier' => $tier,
            'ai_consent' => $request->boolean('ai_consent'),
        ], $meeting->id);

        GenerateMeetingSummary::dispatch($summary, $tier);

        return back()->with('success', 'Permintaan resume AI dibuat. Hasil akan muncul otomatis di panel Resume AI.');
    }

    public function status(Request $request, Meeting $meeting): JsonResponse
    {
        $this->authorize('view', $meeting);

        abort_if($meeting->isE2eEncrypted(), 403, 'Fitur AI tidak tersedia untuk dokumen terenkripsi.');

        $this->failStaleSummaries($meeting);

        $summaries = $meeting->summaries()
            ->with('editor:id,name')
            ->latest('version')
            ->limit(5)
            ->get()
            ->map(fn (AiSummary $summary) => [
                'id' => $summary->id,
                'version' => $summary->version,
                'status' => $summary->status->value,
                'generation_status' => $summary->generation_status,
                'error_message' => $summary->error_message,
                'model' => $summary->model,
                'approved_at' => $summary->approved_at?->toIso8601String(),
                'content' => $summary->content ?? [],
                'sources' => $summary->sources ?? [],
                'usage' => $summary->usage ?? [],
                'is_manually_edited' => (bool) $summary->is_manually_edited,
                'edited_at' => $summary->edited_at?->toIso8601String(),
                'editor' => $summary->editor ? ['id' => $summary->editor->id, 'name' => $summary->editor->name] : null,
            ])
            ->values();

        return response()->json(['summaries' => $summaries]);
    }

    public function approve(Request $request, AiSummary $aiSummary, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $aiSummary->meeting);
        abort_unless($request->user()->hasPermission(Permission::MeetingsAi->value), 403);

        abort_if($aiSummary->meeting->isE2eEncrypted(), 403, 'Fitur AI tidak tersedia untuk dokumen terenkripsi.');

        $aiSummary->update([
            'status' => AiSummaryStatus::Approved,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $audit->log('ai_summary.approved', $aiSummary, 'Menyetujui resume AI', meetingId: $aiSummary->meeting_id);

        return back()->with('success', 'Resume AI disetujui.');
    }

    public function reject(Request $request, AiSummary $aiSummary, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $aiSummary->meeting);
        abort_unless($request->user()->hasPermission(Permission::MeetingsAi->value), 403);

        abort_if($aiSummary->meeting->isE2eEncrypted(), 403, 'Fitur AI tidak tersedia untuk dokumen terenkripsi.');

        $aiSummary->update([
            'status' => AiSummaryStatus::Rejected,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $audit->log('ai_summary.rejected', $aiSummary, 'Menolak resume AI', meetingId: $aiSummary->meeting_id);

        return back()->with('success', 'Resume AI ditolak. Anda dapat membuat versi baru.');
    }

    public function update(
        Request $request,
        AiSummary $aiSummary,
        AiSummaryEditingService $editing,
    ): RedirectResponse {
        $this->authorize('update', $aiSummary->meeting);
        abort_unless($request->user()->hasPermission(Permission::MeetingsAi->value), 403);

        abort_if($aiSummary->meeting->isE2eEncrypted(), 403, 'Fitur AI tidak tersedia untuk dokumen terenkripsi.');

        $validated = $request->validate([
            'content.ringkasan' => ['nullable', 'string', 'max:10000'],
            'content.poin' => ['nullable', 'array', 'max:100'],
            'content.poin.*' => ['string', 'max:2000'],
            'content.keputusan' => ['nullable', 'array', 'max:100'],
            'content.keputusan.*' => ['string', 'max:2000'],
            'content.action_items' => ['sometimes', 'array', 'max:100'],
            'content.action_items.*.title' => ['required', 'string', 'max:255'],
            'content.action_items.*.description' => ['nullable', 'string', 'max:2000'],
            'content.action_items.*.pic_name' => ['nullable', 'string', 'max:255'],
            'content.action_items.*.division_name' => ['nullable', 'string', 'max:255'],
            'content.action_items.*.due_date' => ['nullable', 'string', 'max:50'],
            'content.action_items.*.priority' => ['nullable', 'string', 'max:50'],
        ]);

        $editing->update($aiSummary, $validated['content'] ?? [], $request->user());

        return back()->with('success', 'Resume AI diperbarui.');
    }

    public function revert(
        Request $request,
        AiSummary $aiSummary,
        AiSummaryEditingService $editing,
    ): RedirectResponse {
        $this->authorize('update', $aiSummary->meeting);
        abort_unless($request->user()->hasPermission(Permission::MeetingsAi->value), 403);

        abort_if($aiSummary->meeting->isE2eEncrypted(), 403, 'Fitur AI tidak tersedia untuk dokumen terenkripsi.');

        $editing->revertToOriginal($aiSummary, $request->user());

        return back()->with('success', 'Resume AI dikembalikan ke versi AI asli.');
    }

    public function revisions(Request $request, AiSummary $aiSummary, AiSummaryEditingService $editing): JsonResponse
    {
        $this->authorize('view', $aiSummary->meeting);
        abort_unless($request->user()->hasPermission(Permission::MeetingsAi->value), 403);
        abort_if($aiSummary->meeting->isE2eEncrypted(), 403, 'Fitur AI tidak tersedia untuk dokumen terenkripsi.');

        return response()->json([
            'revisions' => $editing->revisions($aiSummary),
        ]);
    }

    public function applyToMeeting(
        Request $request,
        AiSummary $aiSummary,
        AuditLogger $audit,
        AiSummaryApplier $applier,
    ): RedirectResponse {
        $this->authorize('update', $aiSummary->meeting);
        abort_unless($request->user()->hasPermission(Permission::MeetingsAi->value), 403);

        abort_if($aiSummary->meeting->isE2eEncrypted(), 403, 'Fitur AI tidak tersedia untuk dokumen terenkripsi.');

        if ($aiSummary->status !== AiSummaryStatus::Approved) {
            return back()->with('error', 'Setujui resume AI terlebih dahulu sebelum menerapkan hasilnya.');
        }

        $applied = $applier->apply($aiSummary, notify: true, actor: $request->user());

        if ($applied['decisions'] === 0 && $applied['action_items'] === 0) {
            return back()->with('error', 'Tidak ada keputusan atau tindak lanjut baru pada resume ini.');
        }

        $audit->log(
            'ai_summary.applied',
            $aiSummary,
            "Menerapkan {$applied['decisions']} keputusan dan {$applied['action_items']} tindak lanjut dari resume AI",
            $applied,
            $aiSummary->meeting_id,
        );

        return back()->with(
            'success',
            "{$applied['decisions']} keputusan dan {$applied['action_items']} tindak lanjut dari AI ditambahkan. Periksa PIC dan tenggat sebelum finalisasi.",
        );
    }

    private function failStaleSummaries(Meeting $meeting): void
    {
        $meeting->summaries()
            ->whereIn('generation_status', ['queued', 'processing'])
            ->where('updated_at', '<', now()->subMinutes(10))
            ->update([
                'generation_status' => 'failed',
                'error_message' => 'Proses AI melewati batas waktu. Silakan jalankan ulang resume.',
                'completed_at' => now(),
            ]);
    }
}
