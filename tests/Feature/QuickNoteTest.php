<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Models\Division;
use App\Models\QuickNote;
use App\Models\User;
use App\Notifications\QuickNoteMentionNotification;
use App\Notifications\QuickNoteResponseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuickNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_create_quick_note_and_tag_recipient_with_response_hours(): void
    {
        Notification::fake();

        $creator = User::factory()->create(['role' => 'member']);
        $recipient = User::factory()->create(['role' => 'member']);

        $response = $this->actingAs($creator)->post(route('quick-notes.store'), [
            'title' => 'Ide cepat',
            'content' => $this->contentMentioning($recipient, 'UI UX sistem KoisK MCD bagus nih'),
            'mentions' => [
                ['user_id' => $recipient->id, 'response_hours' => 4],
            ],
        ]);

        $note = QuickNote::query()->firstOrFail();

        $response->assertRedirect(route('quick-notes.edit', $note));

        $this->assertSame($creator->id, $note->user_id);
        $this->assertDatabaseHas('quick_note_mentions', [
            'quick_note_id' => $note->id,
            'user_id' => $recipient->id,
            'response_hours' => 4,
        ]);

        Notification::assertSentTo($recipient, QuickNoteMentionNotification::class);
    }

    public function test_only_creator_mentioned_user_and_admin_can_view_quick_note(): void
    {
        $creator = User::factory()->create(['role' => 'member']);
        $mentioned = User::factory()->create(['role' => 'member']);
        $stranger = User::factory()->create(['role' => 'member']);
        $admin = User::factory()->create(['role' => 'admin']);

        $note = $this->makeNote($creator);
        $note->mentions()->create([
            'user_id' => $mentioned->id,
            'response_hours' => 24,
            'due_at' => now()->addDay(),
        ]);

        $this->actingAs($creator)->get(route('quick-notes.show', $note))->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'quick_note.viewed',
            'auditable_id' => $note->id,
        ]);
        $this->actingAs($mentioned)->get(route('quick-notes.show', $note))->assertOk();
        $this->actingAs($admin)->get(route('quick-notes.show', $note))->assertOk();
        $this->actingAs($stranger)->get(route('quick-notes.show', $note))->assertForbidden();
    }

    public function test_open_quick_note_is_visible_to_every_authenticated_user(): void
    {
        $creator = User::factory()->create(['role' => 'member']);
        $stranger = User::factory()->create(['role' => 'member']);
        $reader = User::factory()->create(['role' => 'reader']);

        $note = $this->makeNote($creator, ['confidentiality' => Confidentiality::Open->value]);

        $this->actingAs($stranger)->get(route('quick-notes.show', $note))->assertOk();
        $this->actingAs($reader)->get(route('quick-notes.show', $note))->assertOk();
    }

    public function test_division_quick_note_is_visible_to_same_division_members(): void
    {
        $division = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $creator = User::factory()->create(['role' => 'member', 'division_id' => $division->id]);
        $colleague = User::factory()->create(['role' => 'member', 'division_id' => $division->id]);
        $outsider = User::factory()->create(['role' => 'member', 'division_id' => $otherDivision->id]);
        $admin = User::factory()->create(['role' => 'admin']);

        $note = $this->makeNote($creator, [
            'confidentiality' => Confidentiality::Division->value,
            'division_id' => $division->id,
        ]);

        $this->actingAs($colleague)->get(route('quick-notes.show', $note))->assertOk();
        $this->actingAs($outsider)->get(route('quick-notes.show', $note))->assertForbidden();
        $this->actingAs($admin)->get(route('quick-notes.show', $note))->assertOk();
    }

    public function test_secret_quick_note_is_only_visible_to_creator_and_mentioned_users(): void
    {
        $creator = User::factory()->create(['role' => 'member']);
        $mentioned = User::factory()->create(['role' => 'member']);
        $admin = User::factory()->create(['role' => 'admin']);
        $stranger = User::factory()->create(['role' => 'member']);
        $superAdmin = User::factory()->create(['role' => 'super_admin']);

        $note = $this->makeNote($creator, ['confidentiality' => Confidentiality::Secret->value]);
        $note->mentions()->create([
            'user_id' => $mentioned->id,
            'response_hours' => 24,
            'due_at' => now()->addDay(),
        ]);

        $this->actingAs($creator)->get(route('quick-notes.show', $note))->assertOk();
        $this->actingAs($mentioned)->get(route('quick-notes.show', $note))->assertOk();
        $this->actingAs($superAdmin)->get(route('quick-notes.show', $note))->assertOk();
        $this->actingAs($admin)->get(route('quick-notes.show', $note))->assertForbidden();
        $this->actingAs($stranger)->get(route('quick-notes.show', $note))->assertForbidden();
    }

    public function test_creator_can_change_quick_note_visibility_and_change_is_audited(): void
    {
        $creator = User::factory()->create(['role' => 'member']);
        $note = $this->makeNote($creator);

        $this->actingAs($creator)
            ->patch(route('quick-notes.update', $note), [
                'confidentiality' => Confidentiality::Secret->value,
            ])
            ->assertRedirect(route('quick-notes.show', $note));

        $this->assertSame(Confidentiality::Secret, $note->fresh()->confidentiality);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'quick_note.confidentiality_changed',
            'auditable_id' => $note->id,
        ]);
    }

    public function test_quick_note_autosave_updates_content_title_mentions_and_returns_json(): void
    {
        Notification::fake();

        $creator = User::factory()->create(['role' => 'member']);
        $recipient = User::factory()->create(['role' => 'member']);
        $note = $this->makeNote($creator);
        $content = $this->contentMentioning($recipient, 'Isi catatan tersimpan otomatis');

        $this->actingAs($creator)
            ->patchJson(route('quick-notes.autosave', $note), [
                'title' => 'Catatan autosave',
                'confidentiality' => Confidentiality::Division->value,
                'content' => $content,
                'mentions' => [
                    ['user_id' => $recipient->id, 'response_hours' => 4],
                ],
            ])
            ->assertOk()
            ->assertJsonStructure(['saved_at', 'note' => ['id', 'title', 'content', 'mentions']]);

        $note->refresh();

        $this->assertSame('Catatan autosave', $note->title);
        $this->assertSame(Confidentiality::Division, $note->confidentiality);
        $this->assertStringContainsString('Isi catatan tersimpan otomatis', $note->content_text);
        $this->assertDatabaseHas('quick_note_mentions', [
            'quick_note_id' => $note->id,
            'user_id' => $recipient->id,
            'response_hours' => 4,
        ]);
        Notification::assertSentTo($recipient, QuickNoteMentionNotification::class);
    }

    public function test_unrelated_user_cannot_autosave_quick_note(): void
    {
        $creator = User::factory()->create(['role' => 'member']);
        $stranger = User::factory()->create(['role' => 'member']);
        $note = $this->makeNote($creator);

        $this->actingAs($stranger)
            ->patchJson(route('quick-notes.autosave', $note), ['title' => 'Tidak boleh'])
            ->assertForbidden();
    }

    public function test_quick_note_autosave_accepts_json_form_data_and_replaces_blob_photos(): void
    {
        Storage::fake('local');

        $creator = User::factory()->create(['role' => 'member']);
        $note = $this->makeNote($creator);
        $content = [
            'type' => 'doc',
            'content' => [
                ['type' => 'image', 'attrs' => ['src' => 'blob:http://localhost/new-photo']],
            ],
        ];

        $this->actingAs($creator)
            ->patch(route('quick-notes.autosave', $note), [
                'title' => 'Dengan foto',
                'content' => json_encode($content, JSON_THROW_ON_ERROR),
                'mentions' => json_encode([], JSON_THROW_ON_ERROR),
                'photos' => [UploadedFile::fake()->image('autosave.jpg')],
            ])
            ->assertOk()
            ->assertJsonPath('note.title', 'Dengan foto');

        $note->refresh();
        $photoId = array_key_first($note->photos ?? []);

        $this->assertNotNull($photoId);
        $this->assertSame($photoId, data_get($note->content, 'content.0.attrs.photoId'));
        Storage::disk('local')->assertExists($note->photos[$photoId]['path']);
    }

    public function test_mentioned_user_can_respond_and_creator_is_notified(): void
    {
        Notification::fake();

        $creator = User::factory()->create(['role' => 'member']);
        $mentioned = User::factory()->create(['role' => 'member']);

        $note = $this->makeNote($creator);
        $mention = $note->mentions()->create([
            'user_id' => $mentioned->id,
            'response_hours' => 4,
            'due_at' => now()->addHours(4),
        ]);

        $this->actingAs($mentioned)
            ->post(route('quick-notes.respond', $note), [
                'response_status' => 'acknowledged',
                'response_body' => 'Sudah saya baca, akan saya masukkan ke agenda.',
            ])
            ->assertRedirect();

        $mention->refresh();

        $this->assertNotNull($mention->responded_at);
        $this->assertSame('acknowledged', $mention->response_status->value);
        $this->assertSame('Sudah saya baca, akan saya masukkan ke agenda.', $mention->response_body);

        Notification::assertSentTo($creator, QuickNoteResponseNotification::class);
    }

    public function test_unrelated_user_cannot_respond_to_quick_note(): void
    {
        $creator = User::factory()->create(['role' => 'member']);
        $mentioned = User::factory()->create(['role' => 'member']);
        $stranger = User::factory()->create(['role' => 'member']);

        $note = $this->makeNote($creator);
        $note->mentions()->create([
            'user_id' => $mentioned->id,
            'response_hours' => 24,
            'due_at' => now()->addDay(),
        ]);

        $this->actingAs($stranger)
            ->post(route('quick-notes.respond', $note), [
                'response_status' => 'acknowledged',
                'response_body' => 'Mencoba merespons.',
            ])
            ->assertForbidden();
    }

    public function test_quick_notes_can_be_filtered_by_division(): void
    {
        $creator = User::factory()->create(['role' => 'member']);
        $it = Division::factory()->create(['name' => 'Teknologi Informasi']);
        $finance = Division::factory()->create(['name' => 'Keuangan']);

        $itNote = $this->makeNote($creator);
        $itNote->update(['division_id' => $it->id]);

        $financeNote = $this->makeNote($creator);
        $financeNote->update(['division_id' => $finance->id]);

        $this->actingAs($creator)
            ->get(route('quick-notes.index', ['division' => $it->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('QuickNotes/Index')
                ->has('notes.data', 1)
                ->where('notes.data.0.id', $itNote->id)
                ->where('filters.division', (string) $it->id)
            );
    }

    public function test_photo_can_be_uploaded_viewed_and_removed(): void
    {
        Storage::fake('local');

        $creator = User::factory()->create(['role' => 'member']);

        $this->actingAs($creator)
            ->post(route('quick-notes.store'), [
                'title' => 'Ide dengan foto',
                'content' => [
                    'type' => 'doc',
                    'content' => [
                        ['type' => 'image', 'attrs' => ['src' => 'blob:http://localhost/preview']],
                        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Keterangan foto']]],
                    ],
                ],
                'photos' => [UploadedFile::fake()->image('ide.jpg', 800, 600)],
            ])
            ->assertRedirect();

        $note = QuickNote::query()->firstOrFail();
        $path = $note->photo_path;
        $photoId = array_key_first($note->photos);

        $this->assertNotNull($path);
        $this->assertNotNull($photoId);
        Storage::disk('local')->assertExists($path);
        $this->assertSame(
            route('quick-notes.photo-item', [$note, $photoId]),
            data_get($note->fresh()->content, 'content.0.attrs.src'),
        );
        $this->assertSame($photoId, data_get($note->fresh()->content, 'content.0.attrs.photoId'));

        $this->actingAs($creator)
            ->get(route('quick-notes.photo-item', [$note, $photoId]))
            ->assertOk();

        $this->actingAs($creator)
            ->get(route('quick-notes.photo', $note))
            ->assertOk();

        $this->actingAs($creator)
            ->patch(route('quick-notes.update', $note), [
                'title' => $note->title,
                'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            ])
            ->assertRedirect();

        $this->assertNull($note->fresh()->photo_path);
        $this->assertNull($note->fresh()->photos);
        Storage::disk('local')->assertMissing($path);
        $this->assertStringNotContainsString('"image"', json_encode($note->fresh()->content));
    }

    public function test_multiple_photos_can_be_attached_to_one_quick_note(): void
    {
        Storage::fake('local');

        $creator = User::factory()->create(['role' => 'member']);

        $this->actingAs($creator)
            ->post(route('quick-notes.store'), [
                'title' => 'Beberapa foto',
                'content' => [
                    'type' => 'doc',
                    'content' => [
                        ['type' => 'image', 'attrs' => ['src' => 'blob:http://localhost/first']],
                        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Foto pertama']]],
                        ['type' => 'image', 'attrs' => ['src' => 'blob:http://localhost/second']],
                        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Foto kedua']]],
                    ],
                ],
                'photos' => [
                    UploadedFile::fake()->image('pertama.jpg'),
                    UploadedFile::fake()->image('kedua.jpg'),
                ],
            ])
            ->assertRedirect();

        $note = QuickNote::query()->firstOrFail();
        $photos = $note->photos;

        $this->assertNotNull($photos);
        $this->assertCount(2, $photos);

        $photoIds = array_keys($photos);
        $firstId = $photoIds[0];
        $secondId = $photoIds[1];

        Storage::disk('local')->assertExists($photos[$firstId]['path']);
        Storage::disk('local')->assertExists($photos[$secondId]['path']);

        $content = $note->content;

        $this->assertSame(route('quick-notes.photo-item', [$note, $firstId]), data_get($content, 'content.0.attrs.src'));
        $this->assertSame(route('quick-notes.photo-item', [$note, $secondId]), data_get($content, 'content.2.attrs.src'));
        $this->assertSame($photos[$firstId]['path'], $note->photo_path);

        $this->actingAs($creator)
            ->get(route('quick-notes.photo-item', [$note, $firstId]))
            ->assertOk();

        $this->actingAs($creator)
            ->get(route('quick-notes.photo-item', [$note, $secondId]))
            ->assertOk();
    }

    public function test_removing_one_image_prunes_only_that_photo(): void
    {
        Storage::fake('local');

        $creator = User::factory()->create(['role' => 'member']);

        $this->actingAs($creator)
            ->post(route('quick-notes.store'), [
                'title' => 'Dua foto',
                'content' => [
                    'type' => 'doc',
                    'content' => [
                        ['type' => 'image', 'attrs' => ['src' => 'blob:http://localhost/first']],
                        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Satu']]],
                        ['type' => 'image', 'attrs' => ['src' => 'blob:http://localhost/second']],
                        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Dua']]],
                    ],
                ],
                'photos' => [
                    UploadedFile::fake()->image('satu.jpg'),
                    UploadedFile::fake()->image('dua.jpg'),
                ],
            ])
            ->assertRedirect();

        $note = QuickNote::query()->firstOrFail();
        $photos = $note->photos;
        $ids = array_keys($photos);
        $firstId = $ids[0];
        $secondId = $ids[1];
        $secondPath = $photos[$secondId]['path'];
        $firstImage = $note->content['content'][0];

        $this->actingAs($creator)
            ->patch(route('quick-notes.update', $note), [
                'title' => $note->title,
                'content' => [
                    'type' => 'doc',
                    'content' => [
                        $firstImage,
                        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Satu']]],
                    ],
                ],
            ])
            ->assertRedirect();

        $note->refresh();

        $this->assertCount(1, $note->photos);
        $this->assertArrayHasKey($firstId, $note->photos);
        $this->assertArrayNotHasKey($secondId, $note->photos);
        Storage::disk('local')->assertExists($photos[$firstId]['path']);
        Storage::disk('local')->assertMissing($secondPath);
    }

    public function test_deleting_quick_note_removes_its_photo(): void
    {
        Storage::fake('local');

        $creator = User::factory()->create(['role' => 'member']);
        $note = $this->makeNote($creator);

        $path = UploadedFile::fake()->image('hapus.jpg')->store('quick-notes', 'local');
        $note->update([
            'photo_path' => $path,
            'photos' => [
                (string) Str::uuid() => ['path' => $path, 'original_name' => 'hapus.jpg'],
            ],
        ]);

        Storage::disk('local')->assertExists($path);

        $this->actingAs($creator)
            ->delete(route('quick-notes.destroy', $note))
            ->assertRedirect(route('quick-notes.index'));

        Storage::disk('local')->assertMissing($path);
    }

    private function makeNote(User $creator, array $attributes = []): QuickNote
    {
        return QuickNote::create([
            'user_id' => $creator->id,
            'division_id' => $creator->division_id,
            'confidentiality' => Confidentiality::Restricted->value,
            'title' => 'Catatan cepat',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            'content_text' => 'Catatan cepat',
            ...$attributes,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function contentMentioning(User $user, string $text): array
    {
        return [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        ['type' => 'text', 'text' => $text.' '],
                        [
                            'type' => 'mention',
                            'attrs' => [
                                'id' => $user->id,
                                'label' => $user->name,
                                'type' => 'person',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
