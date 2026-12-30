<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('composites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_run_id')->constrained('test_runs')->restrictOnDelete();
            $table->uuid('layout_prompt_version_id');
            $table->foreign('layout_prompt_version_id')->references('id')->on('prompt_versions')->restrictOnDelete();
            $table->foreignId('layout_artifact_id')->nullable()->constrained('artifacts')->restrictOnDelete();
            $table->foreignId('render_artifact_id')->nullable()->constrained('artifacts')->nullOnDelete();
            $table->json('bindings');
            $table->json('values');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->foreignId('parent_composite_id')->nullable()->constrained('composites')->nullOnDelete();
            $table->string('status');
            $table->text('error_message')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('composites');
    }
};
