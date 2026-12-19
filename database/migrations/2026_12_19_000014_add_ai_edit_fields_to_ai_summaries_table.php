<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_summaries', function (Blueprint $table) {
            $table->jsonb('original_content')->nullable()->after('content');
            $table->boolean('is_manually_edited')->default(false)->after('original_content');
            $table->foreignId('edited_by')->nullable()->after('generated_by')->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable()->after('edited_by');
        });

        DB::table('ai_summaries')
            ->whereNull('original_content')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('ai_summaries')
                        ->where('id', $row->id)
                        ->update(['original_content' => $row->content]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('ai_summaries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('edited_by');
            $table->dropColumn(['original_content', 'is_manually_edited', 'edited_at']);
        });
    }
};
