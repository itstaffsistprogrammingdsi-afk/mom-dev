<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->string('category', 20)->default('other')->after('kind')->index();
            $table->string('checksum', 64)->nullable()->after('size');
            $table->jsonb('metadata')->nullable()->after('checksum');
        });

        DB::table('attachments')
            ->select(['id', 'kind', 'mime_type'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $category = $this->categoryFor($row->kind, $row->mime_type);

                    DB::table('attachments')
                        ->where('id', $row->id)
                        ->update(['category' => $category]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'checksum', 'metadata']);
        });
    }

    private function categoryFor(?string $kind, ?string $mime): string
    {
        if ($kind === 'link') {
            return 'link';
        }

        if ($kind === 'recording') {
            return 'audio';
        }

        $mime = strtolower((string) $mime);

        return match (true) {
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'image/') => 'image',
            $mime === 'application/pdf' => 'pdf',
            str_contains($mime, 'word') || str_contains($mime, 'excel') || str_contains($mime, 'powerpoint')
                || str_contains($mime, 'opendocument') || str_contains($mime, 'msword') || str_contains($mime, 'ms-excel')
                || str_contains($mime, 'ms-powerpoint') => 'office',
            str_starts_with($mime, 'text/') || in_array($mime, ['application/rtf', 'application/csv'], true) => 'document',
            default => 'other',
        };
    }
};
