<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->string('notetaker_name')->nullable()->after('created_by');
        });

        DB::statement(
            'UPDATE meetings SET notetaker_name = users.name FROM users WHERE users.id = meetings.created_by AND meetings.notetaker_name IS NULL'
        );
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropColumn('notetaker_name');
        });
    }
};
