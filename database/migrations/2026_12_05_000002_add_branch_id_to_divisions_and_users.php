<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $defaultBranchId = DB::table('branches')->where('slug', 'dsi')->value('id');

        if (! $defaultBranchId) {
            $defaultBranchId = DB::table('branches')->insertGetId([
                'name' => 'DSI',
                'slug' => 'dsi',
                'code' => 'DSI',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('divisions', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        DB::table('divisions')->whereNull('branch_id')->update(['branch_id' => $defaultBranchId]);

        Schema::table('divisions', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable(false)->change();
            $table->dropUnique('divisions_name_unique');
            $table->unique(['branch_id', 'name']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('division_id')->constrained()->nullOnDelete();
        });

        DB::table('users')
            ->whereNull('branch_id')
            ->whereNotNull('division_id')
            ->update([
                'branch_id' => DB::raw('(select branch_id from divisions where divisions.id = users.division_id)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::table('divisions', function (Blueprint $table) {
            $table->dropUnique(['branch_id', 'name']);
            $table->dropConstrainedForeignId('branch_id');
            $table->string('name')->unique()->change();
        });
    }
};
