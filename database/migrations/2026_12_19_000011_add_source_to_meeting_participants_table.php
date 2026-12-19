<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_participants', function (Blueprint $table) {
            $table->string('source', 30)->default('manual')->after('attendance');
            $table->index(['meeting_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::table('meeting_participants', function (Blueprint $table) {
            $table->dropIndex(['meeting_id', 'source']);
            $table->dropColumn('source');
        });
    }
};
