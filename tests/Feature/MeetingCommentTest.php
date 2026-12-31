<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingComment;
use App\Models\User;
use App\Notifications\MeetingCommentNotification;
use App\Services\Exports\TiptapHtmlRenderer;
use App\Services\MeetingCommentService;
use App\Services\MeetingContentAnchorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MeetingCommentTest extends TestCase
{
    use RefreshDatabase;

    private function setupDocument(): array
    {
        $notulis = User::factory()->create(['role' => 'notulis', 'name' => 'Rina Notulis']);
        $member = User::factory()->create(['role' => 'member', 'name' => 'Andi Anggota']);
        $reader = User::factory()->create(['role' => 'reader', 'name' => 'Dewi Pembaca']);

        $content = [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'heading',
                    'attrs' => ['level' => 2],
                    'content' => [['type' => 'text', 'text' => 'Pembahasan Utama']],
                ],
                [
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => 'Poin pertama yang perlu dibahas.']],
                ],
                [
                    'type' => 'table',
                    'content' => [
                        [
                            'type' => 'tableRow',
                            'content' => [
                                ['type' => 'tableHeader', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Point Diskusi']]]]],
                                ['type' => 'tableHeader', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Action Plan']]]]],
                            ],
                        ],
                        [
                            'type' => 'tableRow',
                            'content' => [
                                ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Efisiensi anggaran']]]]],
                                ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Susun laporan']]]]],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $meeting = Meeting::factory()->create([
            'title' => 'Rapat Komentar Uji',
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'content' => $content,
            'content_text' => Meeting::contentToText($content),
        ]);

        foreach ([$notulis, $member, $reader] as $participant) {
            $meeting->participants()->create([
                'user_id' => $participant->id,
                'name' => $participant->name,
                'email' => $participant->email,
                'source' => 'manual',
            ]);
        }

        return [$meeting, $notulis, $member, $reader];
    }

    public function test_show_ensures_block_anchors_and_renders_data_block_ids(): void
    {
        [$meeting, $notulis] = $this->setupDocument();

        $this->actingAs($notulis)
            ->get(route('meetings.show', $meeting))
            ->assertOk();

        $meeting->refresh();
        $anchors = app(MeetingContentAnchorService::class)->anchors($meeting->content);

        $this->assertArrayHasKey('doc_block:'.$this->firstAnchorId($meeting->content, 'heading'), $anchors);
        $this->assertNotEmpty(array_filter(array_keys($anchors), fn ($key) => str_starts_with($key, 'sheet_row:')));

        $html = app(TiptapHtmlRenderer::class)->render($meeting->content);
        $this->assertStringContainsString('data-block-id="', $html);
    }

    public function test_comment_thread_reply_mentions_edit_resolve_reopen_and_delete_are_recorded(): void
    {
        Notification::fake();
        [$meeting, $notulis, $member, $reader] = $this->setupDocument();

        // Trigger anchor normalization as the detail page does.
        $this->actingAs($notulis)->get(route('meetings.show', $meeting))->assertOk();
        $meeting->refresh();
        $anchors = app(MeetingContentAnchorService::class)->anchors($meeting->content);
        $sheetKey = collect(array_keys($anchors))->first(fn ($key) => str_starts_with($key, 'sheet_row:'));
        $this->assertNotNull($sheetKey);
        $sheetId = substr($sheetKey, strlen('sheet_row:'));
        $docKey = collect(array_keys($anchors))->first(fn ($key) => str_starts_with($key, 'doc_block:'));
        $this->assertNotNull($docKey);
        $docId = substr($docKey, strlen('doc_block:'));

        $this->actingAs($reader)
            ->post(route('meetings.comments.store', $meeting), [
                'anchor_type' => 'sheet_row',
                'anchor_id' => $sheetId,
                'body' => 'Reader tidak boleh berkomentar.',
            ])
            ->assertForbidden();

        $this->actingAs($notulis)
            ->post(route('meetings.comments.store', $meeting), [
                'anchor_type' => 'sheet_row',
                'anchor_id' => 'tidak-ada',
                'body' => 'Anchor palsu.',
            ])
            ->assertSessionHasErrors('anchor_id');

        $this->actingAs($notulis)
            ->post(route('meetings.comments.store', $meeting), [
                'anchor_type' => 'sheet_row',
                'anchor_id' => $sheetId,
                'body' => '@Andi Anggota tolong cek angka ini.',
            ])
            ->assertRedirect();

        $root = MeetingComment::query()->where('meeting_id', $meeting->id)->whereNull('parent_id')->firstOrFail();
        $this->assertSame('sheet_row', $root->anchor_type);
        $this->assertSame($sheetId, $root->anchor_id);
        $this->assertDatabaseHas('meeting_comment_mentions', ['comment_id' => $root->id, 'user_id' => $member->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'meeting.comment_created', 'meeting_id' => $meeting->id]);
        Notification::assertSentTo($member, MeetingCommentNotification::class);

        Notification::fake();

        $this->actingAs($member)
            ->post(route('meetings.comments.store', $meeting), [
                'anchor_type' => 'sheet_row',
                'anchor_id' => $sheetId,
                'parent_id' => $root->id,
                'body' => 'Sudah saya cek, angkanya sesuai.',
            ])
            ->assertRedirect();

        $reply = MeetingComment::query()->where('parent_id', $root->id)->firstOrFail();
        $this->assertSame($root->id, $reply->parent_id);
        $this->assertSame($member->id, $reply->author_id);
        Notification::assertSentTo($notulis, MeetingCommentNotification::class);

        $payload = app(MeetingCommentService::class)->payload($meeting->fresh());
        $this->assertCount(1, $payload['threads']);
        $this->assertCount(1, $payload['threads'][0]['replies']);
        $this->assertSame(2, $payload['counts'][$sheetKey]['total']);
        $this->assertSame(1, $payload['counts'][$sheetKey]['unresolved']);

        $this->actingAs($member)
            ->post(route('comments.resolve', $root))
            ->assertRedirect();

        $this->assertNotNull($root->fresh()->resolved_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'meeting.comment_resolved']);

        $this->actingAs($member)
            ->delete(route('comments.reopen', $root))
            ->assertRedirect();
        $this->assertNull($root->fresh()->resolved_at);

        $this->actingAs($notulis)
            ->patch(route('comments.update', $root), ['body' => 'Poin sheet yang sudah diperbarui.'])
            ->assertRedirect();
        $this->assertSame('Poin sheet yang sudah diperbarui.', $root->fresh()->body);

        $this->actingAs($member)
            ->delete(route('comments.destroy', $root))
            ->assertForbidden();

        $this->actingAs($notulis)
            ->post(route('meetings.comments.store', $meeting), [
                'anchor_type' => 'doc_block',
                'anchor_id' => $docId,
                'body' => 'Komentar pada poin dokumen.',
            ])
            ->assertRedirect();

        $this->assertSame(2, $meeting->comments()->whereNull('parent_id')->count());

        $this->actingAs($notulis)
            ->delete(route('comments.destroy', $root))
            ->assertRedirect();

        $this->assertDatabaseMissing('meeting_comments', ['id' => $root->id]);
        $this->assertDatabaseMissing('meeting_comments', ['id' => $reply->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'meeting.comment_deleted']);
    }

    private function firstAnchorId(array $content, string $type): ?string
    {
        $found = null;

        $walk = function (array $node) use (&$walk, &$found, $type): void {
            if ($found !== null) {
                return;
            }

            if (($node['type'] ?? null) === $type) {
                $found = $node['attrs']['blockId'] ?? null;

                return;
            }

            foreach ($node['content'] ?? [] as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };

        $walk($content);

        return $found;
    }
}
