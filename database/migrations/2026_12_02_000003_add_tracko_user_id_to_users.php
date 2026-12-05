<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('tracko_user_id')->nullable()->unique();
            $table->timestamp('tracko_linked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['tracko_user_id']);
            $table->dropColumn(['tracko_user_id', 'tracko_linked_at']);
        });
    }
};
