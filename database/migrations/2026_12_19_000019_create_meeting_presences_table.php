<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_id', 64);
            $table->string('status', 20)->default('viewing');
            $table->string('section', 80)->nullable();
            $table->jsonb('context')->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id', 'client_id']);
            $table->index(['meeting_id', 'last_seen_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE meeting_presences ADD CONSTRAINT meeting_presences_status_check CHECK (status IN ('viewing', 'editing'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_presences');
    }
};
