<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['prompt_versions', 'test_runs'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->uuid('style_spec_version_id')->nullable();
                $table->foreign('style_spec_version_id')->references('id')->on('prompt_versions')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['prompt_versions', 'test_runs'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['style_spec_version_id']);
                $table->dropColumn('style_spec_version_id');
            });
        }
    }
};
