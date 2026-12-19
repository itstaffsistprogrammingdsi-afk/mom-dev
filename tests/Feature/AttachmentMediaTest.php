<?php

namespace Tests\Feature;

use App\Enums\AttachmentCategory;
use App\Enums\AttachmentKind;
use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttachmentMediaTest extends TestCase
{
    use RefreshDatabase;

    private function meetingFor(User $user): Meeting
    {
        return Meeting::factory()->create([
            'created_by' => $user->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
    }

    public function test_audio_upload_is_recorded_previewable_and_keeps_metadata(): void
    {
        Storage::fake('local');

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->meetingFor($notulis);
        $audio = UploadedFile::fake()->create('rapat-penting.mp3', 256, 'audio/mpeg');

        $this->actingAs($notulis)
            ->postJson(route('attachments.store', $meeting), ['files' => [$audio]])
            ->assertCreated()
            ->assertJsonPath('attachments.0.category', 'audio')
            ->assertJsonPath('attachments.0.kind', 'recording');

        $attachment = $meeting->attachments()->firstOrFail();

        $this->assertSame(AttachmentCategory::Audio, $attachment->category);
        $this->assertSame(AttachmentKind::Recording, $attachment->kind);
        $this->assertNotNull($attachment->checksum);
        $this->assertSame(64, strlen($attachment->checksum));
        Storage::disk('local')->assertExists($attachment->path);

        $preview = $this->actingAs($notulis)->get(route('attachments.preview', $attachment));

        $preview->assertOk();
        $preview->assertHeader('Content-Type', 'audio/mpeg');
        $this->assertStringStartsWith('inline', (string) $preview->headers->get('Content-Disposition'));
        $preview->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_image_and_pdf_can_be_previewed_but_links_cannot(): void
    {
        Storage::fake('local');

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->meetingFor($notulis);

        $this->actingAs($notulis)
            ->post(route('attachments.store', $meeting), [
                'file' => UploadedFile::fake()->image('foto-kegiatan.png', 120, 80),
            ])
            ->assertRedirect();

        $this->actingAs($notulis)
            ->post(route('attachments.store', $meeting), [
                'file' => UploadedFile::fake()->create('risalah.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->actingAs($notulis)
            ->post(route('attachments.store', $meeting), [
                'url' => 'https://example.com/referensi',
                'name' => 'Referensi eksternal',
            ])
            ->assertRedirect();

        $image = $meeting->attachments()->where('category', 'image')->firstOrFail();
        $pdf = $meeting->attachments()->where('category', 'pdf')->firstOrFail();
        $link = $meeting->attachments()->where('category', 'link')->firstOrFail();

        $imageResponse = $this->actingAs($notulis)->get(route('attachments.preview', $image));
        $imageResponse->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertArrayHasKey('width', $image->metadata);
        $this->assertSame(120, $image->metadata['width']);

        $pdfResponse = $this->actingAs($notulis)->get(route('attachments.preview', $pdf));
        $pdfResponse->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline', (string) $pdfResponse->headers->get('Content-Disposition'));
        $pdfResponse->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($notulis)->get(route('attachments.preview', $link))->assertNotFound();
    }

    public function test_preview_is_forbidden_for_users_without_document_access(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create(['role' => 'notulis']);
        $outsider = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $attachment = $meeting->attachments()->create([
            'uploaded_by' => $owner->id,
            'kind' => AttachmentKind::File,
            'category' => AttachmentCategory::Image,
            'disk' => 'local',
            'path' => 'attachments/test.png',
            'original_name' => 'test.png',
            'mime_type' => 'image/png',
            'size' => 10,
        ]);
        Storage::disk('local')->put('attachments/test.png', 'dummy');

        $this->actingAs($outsider)->get(route('attachments.preview', $attachment))->assertForbidden();
    }

    public function test_disallowed_extension_or_mismatched_mime_is_rejected(): void
    {
        Storage::fake('local');

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->meetingFor($notulis);

        $this->actingAs($notulis)
            ->post(route('attachments.store', $meeting), [
                'file' => UploadedFile::fake()->create('gambar.svg', 10, 'image/svg+xml'),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($notulis)
            ->post(route('attachments.store', $meeting), [
                'file' => UploadedFile::fake()->create('suara.mp3', 10, 'application/x-php'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_oversized_files_are_rejected_per_category_limit(): void
    {
        Storage::fake('local');

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->meetingFor($notulis);

        $this->actingAs($notulis)
            ->post(route('attachments.store', $meeting), [
                'file' => UploadedFile::fake()->create('rapat-panjang.m4a', 30000, 'audio/mp4'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_multiple_office_and_audio_files_can_be_uploaded_in_one_request(): void
    {
        Storage::fake('local');

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->meetingFor($notulis);

        $this->actingAs($notulis)
            ->postJson(route('attachments.store', $meeting), [
                'files' => [
                    UploadedFile::fake()->create('notulen.docx', 200, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
                    UploadedFile::fake()->create('rekaman.wav', 300, 'audio/wav'),
                ],
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'attachments');

        $this->assertDatabaseHas('attachments', ['meeting_id' => $meeting->id, 'category' => 'office']);
        $this->assertDatabaseHas('attachments', ['meeting_id' => $meeting->id, 'category' => 'audio']);
    }
}
