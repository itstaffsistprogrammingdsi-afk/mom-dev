<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('meeting_dispatches')->cascadeOnDelete();
            $table->uuid('batch_id')->nullable();
            $table->string('kind', 20);
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_name');
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_name');
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject')->nullable();
            $table->text('body');
            $table->foreignId('approval_id')->nullable()->constrained('meeting_approvals')->nullOnDelete();
            $table->boolean('is_official')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['meeting_id', 'created_at']);
            $table->index(['recipient_id', 'read_at']);
            $table->index('parent_id');
            $table->index('approval_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE meeting_dispatches ADD CONSTRAINT meeting_dispatches_kind_check CHECK (kind IN ('direct', 'forward', 'reply'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_dispatches');
    }
};
