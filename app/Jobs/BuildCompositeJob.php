<?php

namespace App\Jobs;

use App\Models\Composite;
use App\Services\CompositeRunService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class BuildCompositeJob implements ShouldQueue
{
    use Queueable;

    // One try: another would pay the provider again for the same layout.
    public int $tries = 1;

    // Longer than a provider call plus a render, and shorter than the queue's retry_after.
    public int $timeout = 720;

    public bool $failOnTimeout = true;

    public function __construct(public Composite $composite) {}

    public function handle(CompositeRunService $composites): void
    {
        $composites->build($this->composite);
    }

    public function failed(?Throwable $exception): void
    {
        $message = $exception?->getMessage() ?? 'The composite stopped before it finished.';

        $this->composite->testRun?->failUnfinished($message);
        $this->composite->failUnfinished($message);
    }
}
