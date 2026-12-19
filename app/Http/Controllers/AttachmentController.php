<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentCategory;
use App\Enums\AttachmentKind;
use App\Models\Attachment;
use App\Models\Meeting;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function store(Request $request, Meeting $meeting, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $meeting);

        $maxFiles = max(1, (int) config('attachments.max_files', 10));

        $validated = $request->validate([
            'file' => ['nullable', 'file'],
            'files' => ['nullable', 'array', 'max:'.$maxFiles],
            'files.*' => ['file'],
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $uploaded = [];

        if ($request->hasFile('file')) {
            $uploaded[] = ['file' => $request->file('file'), 'key' => 'file'];
        }

        foreach ($request->file('files', []) as $index => $file) {
            if ($file instanceof UploadedFile) {
                $uploaded[] = ['file' => $file, 'key' => "files.{$index}"];
            }
        }

        if ($uploaded === [] && blank($validated['url'] ?? null)) {
            return back()->with('error', 'Pilih file atau masukkan tautan lampiran.');
        }

        $created = [];

        foreach ($uploaded as $entry) {
            $created[] = $this->storeUploadedFile($meeting, $request->user(), $entry['file'], $entry['key'], $audit);
        }

        if ($created === [] && filled($validated['url'] ?? null)) {
            $name = $this->sanitizeName($validated['name'] ?? $validated['url']);

            $attachment = $meeting->attachments()->create([
                'uploaded_by' => $request->user()->id,
                'kind' => AttachmentKind::Link,
                'category' => AttachmentCategory::Link,
                'disk' => 'local',
                'url' => $validated['url'],
                'original_name' => $name,
                'size' => 0,
            ]);

            $audit->log('attachment.created', $attachment, 'Menambahkan lampiran', meetingId: $meeting->id);
            $created[] = $attachment;
        }

        $message = count($created) === 1
            ? 'Lampiran ditambahkan.'
            : count($created).' lampiran ditambahkan.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'attachments' => $created,
            ], 201);
        }

        return back()->with('success', $message);
    }

    public function preview(Attachment $attachment): BinaryFileResponse
    {
        $this->authorize('view', $attachment->meeting);

        $category = $attachment->category;

        abort_unless(
            $attachment->kind !== AttachmentKind::Link
                && $category instanceof AttachmentCategory
                && $category->isPreviewable(),
            404,
        );

        abort_unless($attachment->path && Storage::disk($attachment->disk)->exists($attachment->path), 404);

        $mime = strtolower((string) $attachment->mime_type);
        $allowedMimes = config("attachments.categories.{$category->value}.mimes", []);

        abort_unless(in_array($mime, $allowedMimes, true), 404);

        $name = $this->sanitizeName($attachment->original_name ?: 'lampiran');
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', Str::ascii($name)) ?: 'lampiran';

        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ];

        return response()->file(Storage::disk($attachment->disk)->path($attachment->path), $headers);
    }

    public function download(Attachment $attachment, AuditLogger $audit): StreamedResponse|RedirectResponse
    {
        $this->authorize('view', $attachment->meeting);

        $audit->log('attachment.downloaded', $attachment, 'Mengunduh lampiran', meetingId: $attachment->meeting_id);

        if ($attachment->kind === AttachmentKind::Link) {
            $url = (string) $attachment->url;

            abort_unless(
                str_starts_with($url, 'http://') || str_starts_with($url, 'https://'),
                422,
                'Tautan lampiran tidak valid.',
            );

            return redirect()->away($url);
        }

        abort_unless($attachment->path && Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }

    public function destroy(Request $request, Attachment $attachment, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $attachment->meeting);

        if ($attachment->kind !== AttachmentKind::Link && $attachment->path) {
            Storage::disk($attachment->disk)->delete($attachment->path);
        }

        $meetingId = $attachment->meeting_id;
        $attachment->delete();

        $audit->log('attachment.deleted', null, 'Menghapus lampiran', meetingId: $meetingId);

        return back()->with('success', 'Lampiran dihapus.');
    }

    private function storeUploadedFile(
        Meeting $meeting,
        User $uploader,
        UploadedFile $file,
        string $errorKey,
        AuditLogger $audit,
    ): Attachment {
        $originalName = $this->sanitizeName($file->getClientOriginalName());
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $categoryKey = $this->categoryForExtension($extension);

        if ($categoryKey === null) {
            throw ValidationException::withMessages([
                $errorKey => $extension === ''
                    ? 'Tipe file tidak didukung.'
                    : "Tipe file .{$extension} tidak didukung.",
            ]);
        }

        $category = AttachmentCategory::from($categoryKey);
        $categoryConfig = config("attachments.categories.{$categoryKey}");
        $maxKb = (int) ($categoryConfig['max_kb'] ?? config('attachments.max_kb', 20480));

        if ($file->getSize() > $maxKb * 1024) {
            throw ValidationException::withMessages([
                $errorKey => 'Ukuran file melebihi batas '.number_format($maxKb / 1024, 0).' MB.',
            ]);
        }

        $mime = strtolower(trim((string) $file->getMimeType()));
        $allowedMimes = array_map('strtolower', $categoryConfig['mimes'] ?? []);

        if ($mime === '' || ! in_array($mime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                $errorKey => 'Jenis file tidak sesuai dengan ekstensinya atau tidak diizinkan.',
            ]);
        }

        if ($extension === '') {
            $originalName .= '.'.$categoryKey;
        }

        $path = $file->store("attachments/{$meeting->id}", 'local');

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                $errorKey => 'File gagal disimpan. Coba lagi.',
            ]);
        }

        $checksum = hash_file('sha256', $file->getRealPath());
        $metadata = null;

        if ($category === AttachmentCategory::Image) {
            $dimensions = @getimagesize($file->getRealPath());

            if (is_array($dimensions)) {
                $metadata = ['width' => (int) $dimensions[0], 'height' => (int) $dimensions[1]];
            }
        }

        $attachment = $meeting->attachments()->create([
            'uploaded_by' => $uploader->id,
            'kind' => $category === AttachmentCategory::Audio ? AttachmentKind::Recording : AttachmentKind::File,
            'category' => $category,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $originalName,
            'mime_type' => $mime,
            'size' => (int) $file->getSize(),
            'checksum' => $checksum ?: null,
            'metadata' => $metadata,
        ]);

        $audit->log(
            'attachment.created',
            $attachment,
            'Menambahkan lampiran',
            ['category' => $category->value, 'mime_type' => $mime],
            $meeting->id,
        );

        return $attachment;
    }

    private function categoryForExtension(string $extension): ?string
    {
        if ($extension === '') {
            return null;
        }

        foreach (config('attachments.categories', []) as $category => $settings) {
            if (in_array($extension, $settings['extensions'] ?? [], true)) {
                return $category;
            }
        }

        return null;
    }

    private function sanitizeName(string $name): string
    {
        $name = str_replace(['\\', '/'], ' ', $name);
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name) ?? $name;
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $name = mb_substr($name, 0, 255);

        return $name !== '' ? $name : 'lampiran';
    }
}
