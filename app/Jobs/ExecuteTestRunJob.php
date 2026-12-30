<?php

namespace App\Jobs;

use App\Models\TestRun;
use App\Services\AdapterExecutor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ExecuteTestRunJob implements ShouldQueue
{
    use Queueable;

    // One try: another would pay the provider again for the same run.
    public int $tries = 1;

    // Longer than a provider call may take, and shorter than the queue's retry_after.
    public int $timeout = 720;

    public bool $failOnTimeout = true;

    public function __construct(public TestRun $testRun) {}

    public function handle(AdapterExecutor $executor): void
    {
        $executor->perform($this->testRun);
    }

    public function failed(?Throwable $exception): void
    {
        $this->testRun->failUnfinished($exception?->getMessage() ?? 'The run stopped before it finished.');
    }
}
