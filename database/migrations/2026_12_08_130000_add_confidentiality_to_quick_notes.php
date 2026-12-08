<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quick_notes', function (Blueprint $table) {
            $table->string('confidentiality', 20)->default('restricted')->after('division_id');
            $table->index(['confidentiality', 'division_id']);
        });
    }

    public function down(): void
    {
        Schema::table('quick_notes', function (Blueprint $table) {
            $table->dropIndex(['confidentiality', 'division_id']);
            $table->dropColumn('confidentiality');
        });
    }
};
