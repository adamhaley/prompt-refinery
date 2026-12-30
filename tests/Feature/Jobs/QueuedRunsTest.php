<?php

namespace Tests\Feature\Jobs;

use App\Adapters\MockAdapterDriver;
use App\Contracts\AdapterExecutionResult;
use App\Contracts\RendererInterface;
use App\Contracts\RenderResult;
use App\Enums\AdapterCategory;
use App\Enums\CompositeStatus;
use App\Enums\TestRunStatus;
use App\EventSourcing\Aggregates\PromptAggregate;
use App\Filament\Resources\Composites\Pages\ViewComposite;
use App\Filament\Resources\TestRuns\Pages\ViewTestRun;
use App\Jobs\BuildCompositeJob;
use App\Jobs\ExecuteTestRunJob;
use App\Models\Adapter;
use App\Models\Composite;
use App\Models\PromptVersion;
use App\Models\TestRun;
use App\Models\User;
use App\Services\AdapterExecutor;
use App\Services\CompositeRunService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

class CountingDriver extends MockAdapterDriver
{
    public static int $calls = 0;

    public static ?string $failure = null;

    public function __construct()
    {
        parent::__construct(simulateDelay: false);
    }

    public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
    {
        self::$calls++;

        return self::$failure === null
            ? parent::execute($adapter, $version)
            : AdapterExecutionResult::failure(self::$failure);
    }
}

class QueuedRunsTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CountingDriver::$calls = 0;
        CountingDriver::$failure = null;
        Storage::fake('artifacts');
        $this->app->instance(RendererInterface::class, new class implements RendererInterface
        {
            public function render(string $html, int $width, int $height): RenderResult
            {
                return RenderResult::success('png');
            }
        });
        Queue::fake();
        $this->actingAs(User::factory()->create());
    }

    #[Test]
    public function it_queues_one_job_per_variant_and_calls_no_provider_yet(): void
    {
        $runs = $this->queueRuns(3);

        Queue::assertPushed(ExecuteTestRunJob::class, 3);
        $this->assertSame([TestRunStatus::Pending], $runs->pluck('status')->unique()->all());
        $this->assertSame(0, CountingDriver::$calls);
    }

    #[Test]
    public function it_never_pays_twice_for_a_run(): void
    {
        $run = $this->queueRuns(1)->first();
        $job = new ExecuteTestRunJob($run);

        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);

        $this->assertSame(1, CountingDriver::$calls);
        $this->assertSame(TestRunStatus::Completed, $run->fresh()->status);
    }

    #[Test]
    public function it_marks_a_run_failed_when_its_job_dies(): void
    {
        $run = $this->queueRuns(1)->first();
        $run->update(['status' => TestRunStatus::Running]);

        (new ExecuteTestRunJob($run))->failed(new RuntimeException('Timed out'));

        $this->assertSame(TestRunStatus::Failed, $run->fresh()->status);
        $this->assertSame('Timed out', $run->fresh()->error_message);
    }

    #[Test]
    public function it_builds_a_composite_in_its_job(): void
    {
        $composite = $this->queueComposite();

        Queue::assertPushed(BuildCompositeJob::class, 1);
        $this->assertSame(CompositeStatus::Pending, $composite->status);
        $this->assertSame(0, CountingDriver::$calls);

        app()->call([new BuildCompositeJob($composite), 'handle']);
        app()->call([new BuildCompositeJob($composite), 'handle']);

        $this->assertSame(CompositeStatus::Rendered, $composite->fresh()->status);
        $this->assertSame(1, CountingDriver::$calls);
    }

    #[Test]
    public function it_shows_the_providers_error_on_a_failed_composite(): void
    {
        CountingDriver::$failure = 'Your credit balance is too low.';
        $composite = $this->queueComposite();

        app()->call([new BuildCompositeJob($composite), 'handle']);

        $this->assertSame(CompositeStatus::Failed, $composite->fresh()->status);
        $this->assertSame('Your credit balance is too low.', $composite->fresh()->error_message);
    }

    #[Test]
    public function it_marks_a_composite_and_its_run_failed_when_the_job_dies(): void
    {
        $composite = $this->queueComposite();

        (new BuildCompositeJob($composite))->failed(new RuntimeException('Timed out'));

        $this->assertSame(CompositeStatus::Failed, $composite->fresh()->status);
        $this->assertSame(TestRunStatus::Failed, $composite->testRun->fresh()->status);
    }

    #[Test]
    public function its_pages_refresh_until_the_work_is_done(): void
    {
        $composite = $this->queueComposite();

        Livewire::test(ViewTestRun::class, ['record' => $composite->test_run_id])->assertSeeHtml('wire:poll.3s');
        $page = Livewire::test(ViewComposite::class, ['record' => $composite->id])
            ->assertSeeHtml('wire:poll.3s')
            ->assertSee('Not rendered yet.');

        app()->call([new BuildCompositeJob($composite), 'handle']);

        $page->call('$refresh')->assertDontSeeHtml('wire:poll.3s')->assertSee('Rendered');
        Livewire::test(ViewTestRun::class, ['record' => $composite->test_run_id])->assertDontSeeHtml('wire:poll.3s');
    }

    #[Test]
    public function saving_a_prompt_still_happens_immediately(): void
    {
        $id = (string) Str::uuid();

        // As the create page does.
        Model::unguarded(fn () => PromptAggregate::retrieve($id)->create(
            name: 'Immediate', slug: 'immediate', summary: null, categories: [], createdBy: auth()->id(),
        )->persist());

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('prompts', ['id' => $id]);
    }

    #[Test]
    public function the_queue_waits_longer_than_any_job_can_run(): void
    {
        $longest = config('refinery.anthropic.timeout') + config('refinery.renderer.timeout');

        foreach ([new ExecuteTestRunJob(new TestRun), new BuildCompositeJob(new Composite)] as $job) {
            $this->assertSame(1, $job->tries);
            $this->assertGreaterThan($longest, $job->timeout);
            $this->assertGreaterThan($job->timeout, config('queue.connections.database.retry_after'));
        }
    }

    private function adapter(): Adapter
    {
        return Adapter::factory()->create(['category' => AdapterCategory::Coding, 'driver_class' => CountingDriver::class]);
    }

    private function queueRuns(int $variants)
    {
        return app(AdapterExecutor::class)->runBatch($this->adapter(), $this->createPromptVersion(), auth()->id(), $variants);
    }

    private function queueComposite(): Composite
    {
        return app(CompositeRunService::class)->run($this->adapter(), $this->createPromptVersion(), [], [], auth()->id());
    }
}
