<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('action_items', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('meeting_id')->constrained('users')->nullOnDelete();
            $table->boolean('is_encrypted')->default(false)->after('notes')->index();
            $table->text('encrypted_payload')->nullable()->after('is_encrypted');
        });

        Schema::table('action_items', function (Blueprint $table) {
            $table->string('title')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('action_items')->whereNull('title')->update(['title' => 'Tugas terenkripsi']);

        Schema::table('action_items', function (Blueprint $table) {
            $table->string('title')->nullable(false)->change();
        });

        Schema::table('action_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['is_encrypted', 'encrypted_payload']);
        });
    }
};
