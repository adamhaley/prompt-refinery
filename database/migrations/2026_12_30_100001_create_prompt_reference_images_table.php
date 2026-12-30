<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompt_reference_images', function (Blueprint $table) {
            $table->id();
            $table->uuid('prompt_version_id');
            $table->string('disk');
            $table->string('path');
            $table->string('filename');
            $table->string('mime_type');
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('position');
            $table->string('caption')->nullable();
            $table->timestamps();

            $table->foreign('prompt_version_id')->references('id')->on('prompt_versions')->cascadeOnDelete();
            $table->index(['prompt_version_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prompt_reference_images');
    }
};
