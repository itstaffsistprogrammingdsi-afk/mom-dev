<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_template_divisions', function (Blueprint $table) {
            $table->foreignId('meeting_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('division_id')->constrained()->cascadeOnDelete();

            $table->primary(['meeting_template_id', 'division_id']);
            $table->index('division_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_template_divisions');
    }
};
