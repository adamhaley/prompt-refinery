<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('primitives', function (Blueprint $table) {
            $table->uuid('style_spec_version_id')->nullable();
            $table->foreign('style_spec_version_id')->references('id')->on('prompt_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('primitives', function (Blueprint $table) {
            $table->dropForeign(['style_spec_version_id']);
            $table->dropColumn('style_spec_version_id');
        });
    }
};
