<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\MeetingComment;
use App\Models\User;
use App\Notifications\MeetingCommentNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeetingCommentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MeetingContentAnchorService $anchors,
        private readonly MeetingDocumentMemberResolver $members,
    ) {}

    /**
     * @return array{threads: array<int, array<string, mixed>>, counts: array<string, array{total: int, unresolved: int}>}
     */
    public function payload(Meeting $meeting): array
    {
        $comments = $meeting->comments()
            ->with(['mentions:id,name', 'resolver:id,name'])
            ->orderBy('id')
            ->get();

        $replies = $comments->whereNotNull('parent_id')->groupBy('parent_id');
        $roots = $comments->whereNull('parent_id')->values();

        $counts = [];
        $threads = $roots->map(function (MeetingComment $root) use ($replies, &$counts) {
            $threadReplies = $replies->get($root->id, collect());
            $key = $root->anchor_type.':'.$root->anchor_id;
            $counts[$key] ??= ['total' => 0, 'unresolved' => 0];
            $counts[$key]['total'] += 1 + $threadReplies->count();

            if ($root->resolved_at === null) {
                $counts[$key]['unresolved'] += 1;
            }

            return [
                'id' => $root->id,
                'parent_id' => null,
                'anchor_type' => $root->anchor_type,
                'anchor_id' => $root->anchor_id,
                'anchor_label' => $root->anchor_label,
                'body' => $root->body,
                'author' => $root->author_id ? ['id' => $root->author_id, 'name' => $root->author_name] : null,
                'author_id' => $root->author_id,
                'author_name' => $root->author_name,
                'mentions' => $root->mentions->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->values()->all(),
                'resolved_at' => $root->resolved_at?->toIso8601String(),
                'resolved_by' => $root->resolver ? ['id' => $root->resolver->id, 'name' => $root->resolver->name] : null,
                'created_at' => $root->created_at?->toIso8601String(),
                'replies' => $threadReplies->map(fn (MeetingComment $reply) => [
                    'id' => $reply->id,
                    'parent_id' => $reply->parent_id,
                    'body' => $reply->body,
                    'author_id' => $reply->author_id,
                    'author_name' => $reply->author_name,
                    'author' => $reply->author_id ? ['id' => $reply->author_id, 'name' => $reply->author_name] : null,
                    'mentions' => $reply->mentions->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->values()->all(),
                    'created_at' => $reply->created_at?->toIso8601String(),
                ])->values()->all(),
            ];
        })->values()->all();

        return ['threads' => $threads, 'counts' => $counts];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Meeting $meeting, User $author, array $data): MeetingComment
    {
        $this->anchors->ensureMeeting($meeting);
        $meeting->refresh();

        $parentRoot = null;

        if (! empty($data['parent_id'])) {
            $parent = MeetingComment::query()
                ->where('meeting_id', $meeting->id)
                ->find($data['parent_id']);

            if (! $parent) {
                throw ValidationException::withMessages(['parent_id' => 'Komentar induk tidak ditemukan.']);
            }

            $parentRoot = $parent->parent_id
                ? MeetingComment::query()->where('meeting_id', $meeting->id)->find($parent->parent_id)
                : $parent;

            if (! $parentRoot) {
                throw ValidationException::withMessages(['parent_id' => 'Komentar induk tidak ditemukan.']);
            }

            $anchorType = $parentRoot->anchor_type;
            $anchorId = $parentRoot->anchor_id;
            $anchorLabel = $parentRoot->anchor_label;
        } else {
            $anchorType = (string) ($data['anchor_type'] ?? '');
            $anchorId = (string) ($data['anchor_id'] ?? '');
            $book = $this->anchors->anchors($meeting->content);

            if (! in_array($anchorType, ['doc_block', 'sheet_row'], true)) {
                throw ValidationException::withMessages(['anchor_type' => 'Jenis anchor komentar tidak valid.']);
            }

            $anchor = $book["{$anchorType}:{$anchorId}"] ?? null;

            if (! $anchor) {
                throw ValidationException::withMessages(['anchor_id' => 'Poin notulensi tidak ditemukan pada isi dokumen.']);
            }

            $anchorLabel = $anchor['label'];
        }

        $body = trim((string) ($data['body'] ?? ''));

        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Isi komentar wajib diisi.']);
        }

        $mentionedIds = $this->resolveMentionedUserIds($meeting, $body, $data['mentioned_user_ids'] ?? [], $author->id);

        $comment = $meeting->comments()->create([
            'parent_id' => $parentRoot?->id,
            'author_id' => $author->id,
            'author_name' => $author->name,
            'anchor_type' => $anchorType,
            'anchor_id' => $anchorId,
            'anchor_label' => $anchorLabel,
            'body' => $body,
        ]);

        if ($mentionedIds->isNotEmpty()) {
            $comment->mentions()->sync($mentionedIds->all());
        }

        $this->audit->log(
            'meeting.comment_created',
            $meeting,
            $parentRoot ? 'Membalas komentar dokumen' : 'Menambahkan komentar pada poin dokumen',
            [
                'comment_id' => $comment->id,
                'parent_id' => $parentRoot?->id,
                'anchor_type' => $anchorType,
                'anchor_id' => $anchorId,
                'mentioned_user_ids' => $mentionedIds->all(),
            ],
            $meeting->id,
        );

        $comment->load(['mentions:id,name']);

        $notifiedIds = $mentionedIds->all();

        foreach ($mentionedIds as $userId) {
            $user = User::query()->find($userId);

            if ($user && (int) $user->id !== (int) $author->id) {
                $user->notify(new MeetingCommentNotification($meeting, $comment, 'mention'));
            }
        }

        if ($parentRoot && $parentRoot->author_id && (int) $parentRoot->author_id !== (int) $author->id && ! in_array((int) $parentRoot->author_id, $notifiedIds, true)) {
            $rootAuthor = User::query()->find($parentRoot->author_id);

            if ($rootAuthor) {
                $rootAuthor->notify(new MeetingCommentNotification($meeting, $comment, 'reply'));
            }
        }

        return $comment;
    }

    public function update(MeetingComment $comment, User $actor, string $body): MeetingComment
    {
        $meeting = $comment->meeting;
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Isi komentar wajib diisi.']);
        }

        $previousMentionIds = $comment->mentions()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $mentionedIds = $this->resolveMentionedUserIds($meeting, $body, [], (int) $comment->author_id);

        $comment->update(['body' => $body]);
        $comment->mentions()->sync($mentionedIds->all());

        $this->audit->log(
            'meeting.comment_updated',
            $meeting,
            'Menyunting komentar dokumen',
            ['comment_id' => $comment->id],
            $meeting->id,
        );

        $newMentionIds = $mentionedIds->diff($previousMentionIds)->values();

        foreach ($newMentionIds as $userId) {
            if ((int) $userId === (int) $actor->id) {
                continue;
            }

            $user = User::query()->find($userId);

            if ($user) {
                $user->notify(new MeetingCommentNotification($meeting, $comment->fresh(['mentions:id,name']), 'mention'));
            }
        }

        return $comment->fresh(['mentions:id,name']);
    }

    public function delete(MeetingComment $comment, User $actor): void
    {
        $meeting = $comment->meeting;
        $commentId = $comment->id;
        $comment->delete();

        $this->audit->log(
            'meeting.comment_deleted',
            $meeting,
            'Menghapus komentar dokumen',
            ['comment_id' => $commentId],
            $meeting->id,
        );
    }

    public function setResolved(MeetingComment $comment, User $actor, bool $resolved): MeetingComment
    {
        $meeting = $comment->meeting;
        $rootId = $comment->parent_id ?? $comment->id;
        $root = MeetingComment::query()
            ->where('meeting_id', $meeting->id)
            ->findOrFail($rootId);

        if ($resolved) {
            if ($root->resolved_at === null) {
                $root->update(['resolved_at' => now(), 'resolved_by' => $actor->id]);
            }
        } else {
            $root->update(['resolved_at' => null, 'resolved_by' => null]);
        }

        $this->audit->log(
            $resolved ? 'meeting.comment_resolved' : 'meeting.comment_reopened',
            $meeting,
            $resolved ? 'Menandai komentar selesai' : 'Membuka kembali komentar',
            ['comment_id' => $root->id],
            $meeting->id,
        );

        return $root->fresh();
    }

    /**
     * @param  array<int, int|string>  $explicitIds
     * @return Collection<int, int>
     */
    public function resolveMentionedUserIds(Meeting $meeting, string $body, array $explicitIds = [], ?int $excludeUserId = null): Collection
    {
        $memberUsers = $this->members->resolve($meeting, null);
        $memberIds = $memberUsers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $explicit = collect($explicitIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();

        if ($explicit->diff($memberIds)->isNotEmpty()) {
            throw ValidationException::withMessages(['mentioned_user_ids' => 'Pengguna yang disebut harus merupakan anggota dokumen.']);
        }

        $lowerBody = mb_strtolower($body);
        $detected = $memberUsers
            ->filter(fn (User $user) => $user->name !== '' && str_contains($lowerBody, '@'.mb_strtolower($user->name)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        return $explicit
            ->merge($detected)
            ->filter(fn (int $id) => $id !== $excludeUserId)
            ->unique()
            ->values();
    }
}
