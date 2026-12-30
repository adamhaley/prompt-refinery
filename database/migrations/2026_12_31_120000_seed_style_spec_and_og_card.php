<?php

use Database\Seeders\StyleSpecSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Seed the house style spec, icon generator and OG card layout.
     */
    public function up(): void
    {
        app(StyleSpecSeeder::class)->run();
    }

    /**
     * Seeded data is never deleted.
     */
    public function down(): void {}
};
