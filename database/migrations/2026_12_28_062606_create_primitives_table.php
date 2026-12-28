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
        Schema::create('primitives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('primitive_type_id')->constrained('primitive_types')->restrictOnDelete();
            $table->string('name');
            $table->foreignId('source_artifact_id')->constrained('artifacts')->restrictOnDelete();
            $table->foreignId('artifact_id')->constrained('artifacts')->restrictOnDelete();
            $table->foreignId('test_run_id')->constrained('test_runs')->restrictOnDelete();
            $table->uuid('prompt_version_id');
            $table->foreign('prompt_version_id')->references('id')->on('prompt_versions')->restrictOnDelete();
            $table->foreignId('adapter_id')->constrained('adapters')->restrictOnDelete();
            $table->json('tags');
            $table->json('post_processing_applied');
            $table->string('status')->default('active');
            $table->foreignId('promoted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->index(['primitive_type_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('primitives');
    }
};
