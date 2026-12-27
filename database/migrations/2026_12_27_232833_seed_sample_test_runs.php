<?php

use App\Services\AdapterExecutor;
use Database\Seeders\TestRunSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Seed sample test runs on databases seeded before TestRunSeeder existed.
     */
    public function up(): void
    {
        app(TestRunSeeder::class)->run(app(AdapterExecutor::class));
    }

    /**
     * Seeded data is never deleted.
     */
    public function down(): void {}
};
