<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->boolean('is_e2e_encrypted')->default(false)->after('content_text')->index();
            $table->text('e2e_wrapped_key')->nullable()->after('is_e2e_encrypted');
            $table->string('e2e_kdf_salt', 64)->nullable()->after('e2e_wrapped_key');
            $table->unsignedInteger('e2e_kdf_iterations')->nullable()->after('e2e_kdf_salt');
            $table->unsignedSmallInteger('e2e_version')->default(1)->after('e2e_kdf_iterations');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropColumn([
                'is_e2e_encrypted',
                'e2e_wrapped_key',
                'e2e_kdf_salt',
                'e2e_kdf_iterations',
                'e2e_version',
            ]);
        });
    }
};
