<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_summary_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_summary_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->jsonb('content');
            $table->string('source', 20)->default('ai');
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['ai_summary_id', 'version']);
            $table->index('source');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_summary_revisions ADD CONSTRAINT ai_summary_revisions_source_check CHECK (source IN ('ai', 'manual', 'revert'))");
        }

        DB::table('ai_summaries')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('ai_summary_revisions')
                    ->whereColumn('ai_summary_revisions.ai_summary_id', 'ai_summaries.id');
            })
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('ai_summary_revisions')->insert([
                        'ai_summary_id' => $row->id,
                        'version' => 1,
                        'content' => $row->original_content ?? $row->content ?? json_encode([]),
                        'source' => 'ai',
                        'edited_by' => null,
                        'created_at' => $row->created_at ?? now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_summary_revisions');
    }
};
