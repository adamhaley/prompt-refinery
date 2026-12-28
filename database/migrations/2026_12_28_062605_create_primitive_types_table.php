<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('primitive_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('layer')->default(1);
            $table->json('allowed_mime_types');
            $table->string('aspect_ratio')->nullable();
            $table->unsignedInteger('min_width')->nullable();
            $table->unsignedInteger('max_width')->nullable();
            $table->unsignedInteger('min_height')->nullable();
            $table->unsignedInteger('max_height')->nullable();
            $table->unsignedBigInteger('max_file_bytes')->nullable();
            $table->string('background_rule')->default('any');
            $table->json('post_processing_steps');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('primitive_types');
    }
};
