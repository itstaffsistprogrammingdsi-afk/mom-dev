<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('action_items', function (Blueprint $table) {
            $table->uuid('tracko_card_id')->nullable()->unique();
            $table->uuid('tracko_board_id')->nullable();
            $table->uuid('tracko_campaign_id')->nullable();
            $table->uuid('tracko_workspace_id')->nullable();
            $table->string('tracko_board_name')->nullable();
            $table->string('tracko_card_url', 2048)->nullable();
            $table->timestamp('tracko_pushed_at')->nullable();
            $table->foreignId('tracko_pushed_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('action_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tracko_pushed_by');
            $table->dropColumn([
                'tracko_card_id',
                'tracko_board_id',
                'tracko_campaign_id',
                'tracko_workspace_id',
                'tracko_board_name',
                'tracko_card_url',
                'tracko_pushed_at',
            ]);
        });
    }
};
