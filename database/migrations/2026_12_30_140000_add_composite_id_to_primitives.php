<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('primitives', function (Blueprint $table) {
            $table->foreignId('composite_id')->nullable()->constrained('composites')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('primitives', function (Blueprint $table) {
            $table->dropConstrainedForeignId('composite_id');
        });
    }
};
