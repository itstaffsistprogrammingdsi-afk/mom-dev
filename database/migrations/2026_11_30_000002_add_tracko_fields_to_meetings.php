<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->uuid('tracko_card_id')->nullable()->unique();
            $table->uuid('tracko_board_id')->nullable();
            $table->uuid('tracko_campaign_id')->nullable();
            $table->uuid('tracko_workspace_id')->nullable();
            $table->string('tracko_board_name')->nullable();
            $table->string('tracko_card_url', 2048)->nullable();
            $table->jsonb('tracko_card_payload')->nullable();
            $table->timestamp('tracko_pushed_at')->nullable();
            $table->foreignId('tracko_pushed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tracko_sync_status', 20)->default('idle');
            $table->text('tracko_sync_error')->nullable();
            $table->timestamp('tracko_synced_at')->nullable();
            $table->unsignedInteger('tracko_attachments_total')->default(0);
            $table->unsignedInteger('tracko_attachments_synced')->default(0);
            $table->unsignedInteger('tracko_tasks_total')->default(0);
            $table->unsignedInteger('tracko_tasks_created')->default(0);

            $table->index('tracko_sync_status');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropIndex(['tracko_sync_status']);
            $table->dropConstrainedForeignId('tracko_pushed_by');
            $table->dropColumn([
                'tracko_card_id',
                'tracko_board_id',
                'tracko_campaign_id',
                'tracko_workspace_id',
                'tracko_board_name',
                'tracko_card_url',
                'tracko_card_payload',
                'tracko_pushed_at',
                'tracko_sync_status',
                'tracko_sync_error',
                'tracko_synced_at',
                'tracko_attachments_total',
                'tracko_attachments_synced',
                'tracko_tasks_total',
                'tracko_tasks_created',
            ]);
        });
    }
};
