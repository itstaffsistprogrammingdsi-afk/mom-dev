<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('stage')->default(1);
            $table->string('status', 30)->default('pending');
            $table->text('reason')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('signature_original_name')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id']);
            $table->index(['meeting_id', 'stage', 'status']);
            $table->index(['user_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE meeting_approvals ADD CONSTRAINT meeting_approvals_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'revision_requested'))");
            DB::statement('ALTER TABLE meeting_approvals ADD CONSTRAINT meeting_approvals_stage_check CHECK (stage >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_approvals');
    }
};
