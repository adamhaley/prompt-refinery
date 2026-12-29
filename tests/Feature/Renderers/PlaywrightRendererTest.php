<?php

namespace Tests\Feature\Renderers;

use App\Contracts\RendererInterface;
use App\Contracts\RenderResult;
use App\Renderers\PlaywrightRenderer;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

#[CoversClass(PlaywrightRenderer::class)]
#[CoversClass(RenderResult::class)]
class PlaywrightRendererTest extends TestCase
{
    private const PNG_BYTES = "\x89PNG\r\n\x1a\nfake-png-bytes";

    #[Test]
    public function it_is_bound_as_the_renderer(): void
    {
        $this->assertInstanceOf(PlaywrightRenderer::class, app(RendererInterface::class));
    }

    #[Test]
    public function it_runs_the_render_script_with_the_configured_arguments(): void
    {
        config()->set('refinery.renderer.node_binary', '/opt/node/bin/node');
        config()->set('refinery.renderer.script', '/srv/render-html.mjs');
        config()->set('refinery.renderer.timeout', 15);
        config()->set('refinery.renderer.device_scale_factor', 2);

        $capturedHtml = null;

        Process::fake(function (PendingProcess $process) use (&$capturedHtml) {
            $capturedHtml = file_get_contents($process->command[2]);
            file_put_contents($process->command[3], self::PNG_BYTES);

            return Process::result();
        });

        $result = app(PlaywrightRenderer::class)->render('<h1>Hello</h1>', 1280, 720);

        $this->assertTrue($result->succeeded);
        $this->assertSame('<h1>Hello</h1>', $capturedHtml);

        Process::assertRanTimes(function (PendingProcess $process): bool {
            $command = $process->command;

            return is_array($command)
                && count($command) === 7
                && $command[0] === '/opt/node/bin/node'
                && $command[1] === '/srv/render-html.mjs'
                && str_ends_with($command[2], '.html')
                && str_ends_with($command[3], '.png')
                && $command[4] === '1280'
                && $command[5] === '720'
                && $command[6] === '2'
                && $process->timeout === 15;
        }, 1);
    }

    #[Test]
    public function it_uses_default_configuration(): void
    {
        $this->assertSame('node', config('refinery.renderer.node_binary'));
        $this->assertSame(resource_path('js/render/render-html.mjs'), config('refinery.renderer.script'));
        $this->assertSame(60, config('refinery.renderer.timeout'));
        $this->assertEquals(1, config('refinery.renderer.device_scale_factor'));

        Process::fake();

        app(PlaywrightRenderer::class)->render('<p>Hi</p>', 800, 600);

        Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'node'
            && $process->command[1] === resource_path('js/render/render-html.mjs')
            && $process->command[6] === '1'
            && $process->timeout === 60);
    }

    #[Test]
    public function it_returns_the_png_and_cleans_up_temp_files_on_success(): void
    {
        $paths = [];

        Process::fake(function (PendingProcess $process) use (&$paths) {
            $paths = [$process->command[2], $process->command[3]];
            file_put_contents($process->command[3], self::PNG_BYTES);

            return Process::result();
        });

        $result = app(PlaywrightRenderer::class)->render('<p>Hi</p>', 800, 600);

        $this->assertTrue($result->succeeded);
        $this->assertSame(self::PNG_BYTES, $result->png);
        $this->assertNull($result->errorMessage);
        $this->assertFileDoesNotExist($paths[0]);
        $this->assertFileDoesNotExist($paths[1]);
        $this->assertDirectoryDoesNotExist(dirname($paths[0]));
    }

    #[Test]
    public function it_fails_when_the_process_succeeds_without_writing_a_png(): void
    {
        Process::fake();

        $result = app(PlaywrightRenderer::class)->render('<p>Hi</p>', 800, 600);

        $this->assertFalse($result->succeeded);
        $this->assertNull($result->png);
        $this->assertSame('Renderer did not produce a PNG.', $result->errorMessage);
    }

    #[Test]
    public function it_returns_stderr_when_the_process_fails(): void
    {
        $inputPath = null;

        Process::fake(function (PendingProcess $process) use (&$inputPath) {
            $inputPath = $process->command[2];

            return Process::result(errorOutput: "Error: browserType.launch: Executable doesn't exist\n", exitCode: 1);
        });

        $result = app(PlaywrightRenderer::class)->render('<p>Hi</p>', 800, 600);

        $this->assertFalse($result->succeeded);
        $this->assertNull($result->png);
        $this->assertSame("Error: browserType.launch: Executable doesn't exist", $result->errorMessage);
        $this->assertFileDoesNotExist($inputPath);
    }

    #[Test]
    public function it_reports_the_exit_code_when_a_failed_process_has_no_stderr(): void
    {
        Process::fake(['*' => Process::result(exitCode: 3)]);

        $result = app(PlaywrightRenderer::class)->render('<p>Hi</p>', 800, 600);

        $this->assertFalse($result->succeeded);
        $this->assertSame('Renderer exited with code 3.', $result->errorMessage);
    }

    #[Test]
    public function it_returns_a_failure_when_the_process_times_out(): void
    {
        config()->set('refinery.renderer.timeout', 5);

        $inputPath = null;

        Process::fake(function (PendingProcess $process) use (&$inputPath) {
            $inputPath = $process->command[2];

            throw new ProcessTimedOutException(
                new SymfonyProcessTimedOutException(
                    new SymfonyProcess(['node']),
                    SymfonyProcessTimedOutException::TYPE_GENERAL,
                ),
                new FakeProcessResult(exitCode: 143),
            );
        });

        $result = app(PlaywrightRenderer::class)->render('<p>Hi</p>', 800, 600);

        $this->assertFalse($result->succeeded);
        $this->assertNull($result->png);
        $this->assertSame('Renderer timed out after 5 seconds.', $result->errorMessage);
        $this->assertFileDoesNotExist($inputPath);
    }
}
