<?php

use App\Models\Adapter;
use Database\Seeders\AdapterSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Deploys don't run the seeders, so give existing installs the new models without touching
     * the adapters they already have. A fresh database gets everything from the seeder.
     */
    public function up(): void
    {
        if (Adapter::query()->doesntExist()) {
            return;
        }

        foreach (AdapterSeeder::currentClaudeAdapters() as $adapter) {
            Adapter::query()->firstOrCreate(['slug' => $adapter['slug']], $adapter);
        }
    }

    public function down(): void
    {
        // Runs may already refer to these adapters.
    }
};
