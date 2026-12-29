<?php

use Database\Seeders\PrimitiveSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Seed a sample primitive on databases seeded before PrimitiveSeeder existed.
     */
    public function up(): void
    {
        app(PrimitiveSeeder::class)->run();
    }

    /**
     * Seeded data is never deleted.
     */
    public function down(): void {}
};
