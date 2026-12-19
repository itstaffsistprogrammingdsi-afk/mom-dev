<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingComment;
use App\Services\MeetingCommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeetingCommentController extends Controller
{
    public function index(Request $request, Meeting $meeting, MeetingCommentService $comments): JsonResponse
    {
        $this->authorize('view', $meeting);
        abort_if($meeting->isE2eEncrypted(), 403, 'Komentar tidak tersedia untuk dokumen terenkripsi.');

        return response()->json($comments->payload($meeting));
    }

    public function store(Request $request, Meeting $meeting, MeetingCommentService $comments): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $meeting);
        abort_unless($request->user()->can('participateInComment', $meeting), 403);
        abort_if($meeting->isE2eEncrypted(), 403, 'Komentar tidak tersedia untuk dokumen terenkripsi.');

        $validated = $request->validate([
            'anchor_type' => ['required', Rule::in(['doc_block', 'sheet_row'])],
            'anchor_id' => ['required', 'string', 'max:120'],
            'anchor_label' => ['nullable', 'string', 'max:1000'],
            'body' => ['required', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer'],
            'mentioned_user_ids' => ['nullable', 'array', 'max:20'],
            'mentioned_user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $comment = $comments->create($meeting, $request->user(), $validated);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $comment->parent_id ? 'Balasan komentar ditambahkan.' : 'Komentar ditambahkan.',
                'comment' => $comment,
                'comments' => $comments->payload($meeting->fresh()),
            ], 201);
        }

        return back()->with('success', $comment->parent_id ? 'Balasan komentar ditambahkan.' : 'Komentar ditambahkan.');
    }

    public function update(Request $request, MeetingComment $comment, MeetingCommentService $comments): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $comment->meeting);
        abort_if($comment->meeting->isE2eEncrypted(), 403, 'Komentar tidak tersedia untuk dokumen terenkripsi.');
        abort_unless($this->canModify($request, $comment), 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $updated = $comments->update($comment, $request->user(), $validated['body']);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Komentar diperbarui.',
                'comment' => $updated,
                'comments' => $comments->payload($comment->meeting),
            ]);
        }

        return back()->with('success', 'Komentar diperbarui.');
    }

    public function destroy(Request $request, MeetingComment $comment, MeetingCommentService $comments): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $comment->meeting);
        abort_if($comment->meeting->isE2eEncrypted(), 403, 'Komentar tidak tersedia untuk dokumen terenkripsi.');
        abort_unless($this->canModify($request, $comment), 403);

        $meeting = $comment->meeting;
        $comments->delete($comment, $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Komentar dihapus.',
                'comments' => $comments->payload($meeting),
            ]);
        }

        return back()->with('success', 'Komentar dihapus.');
    }

    public function resolve(Request $request, MeetingComment $comment, MeetingCommentService $comments): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $comment->meeting);
        abort_unless($request->user()->can('participateInComment', $comment->meeting), 403);
        abort_if($comment->meeting->isE2eEncrypted(), 403, 'Komentar tidak tersedia untuk dokumen terenkripsi.');

        $comments->setResolved($comment, $request->user(), true);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Komentar ditandai selesai.',
                'comments' => $comments->payload($comment->meeting),
            ]);
        }

        return back()->with('success', 'Komentar ditandai selesai.');
    }

    public function reopen(Request $request, MeetingComment $comment, MeetingCommentService $comments): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $comment->meeting);
        abort_unless($request->user()->can('participateInComment', $comment->meeting), 403);
        abort_if($comment->meeting->isE2eEncrypted(), 403, 'Komentar tidak tersedia untuk dokumen terenkripsi.');

        $comments->setResolved($comment, $request->user(), false);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Komentar dibuka kembali.',
                'comments' => $comments->payload($comment->meeting),
            ]);
        }

        return back()->with('success', 'Komentar dibuka kembali.');
    }

    private function canModify(Request $request, MeetingComment $comment): bool
    {
        $user = $request->user();

        return $user !== null && ($user->isAdmin() || (int) $comment->author_id === (int) $user->id);
    }
}
