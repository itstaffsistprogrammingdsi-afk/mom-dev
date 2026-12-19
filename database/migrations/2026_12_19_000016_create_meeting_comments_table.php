<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('meeting_comments')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->string('anchor_type', 30);
            $table->string('anchor_id', 120);
            $table->text('anchor_label')->nullable();
            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['meeting_id', 'anchor_type', 'anchor_id'], 'meeting_comments_anchor_index');
            $table->index('parent_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE meeting_comments ADD CONSTRAINT meeting_comments_anchor_type_check CHECK (anchor_type IN ('doc_block', 'sheet_row'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_comments');
    }
};
