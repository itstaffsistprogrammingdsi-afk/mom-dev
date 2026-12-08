<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->string('share_password_hash')->nullable()->after('confidentiality');
            $table->timestamp('share_password_set_at')->nullable()->after('share_password_hash');
            $table->foreignId('share_password_set_by')
                ->nullable()
                ->after('share_password_set_at')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::create('meeting_share_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_share_invites');

        Schema::table('meetings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('share_password_set_by');
            $table->dropColumn(['share_password_hash', 'share_password_set_at']);
        });
    }
};
