<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('code', 50)->nullable()->unique();
            $table->string('type', 20)->default('branch');
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('branch_id');
            $table->index('is_active');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_type_check CHECK (type IN ('branch', 'office', 'clinic', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
