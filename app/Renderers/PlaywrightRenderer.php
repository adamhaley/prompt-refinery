<?php

namespace App\Renderers;

use App\Contracts\RendererInterface;
use App\Contracts\RenderResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

class PlaywrightRenderer implements RendererInterface
{
    public function render(string $html, int $width, int $height): RenderResult
    {
        $workingDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'playwright-render-'.Str::uuid();
        $inputHtmlPath = $workingDirectory.DIRECTORY_SEPARATOR.'input.html';
        $outputPngPath = $workingDirectory.DIRECTORY_SEPARATOR.'output.png';

        try {
            File::ensureDirectoryExists($workingDirectory);
            File::put($inputHtmlPath, $html);

            $timeout = (int) config('refinery.renderer.timeout', 60);

            try {
                $result = Process::timeout($timeout)->run([
                    (string) config('refinery.renderer.node_binary', 'node'),
                    (string) config('refinery.renderer.script', resource_path('js/render/render-html.mjs')),
                    $inputHtmlPath,
                    $outputPngPath,
                    (string) $width,
                    (string) $height,
                    (string) config('refinery.renderer.device_scale_factor', 1),
                ]);
            } catch (ProcessTimedOutException) {
                return RenderResult::failure("Renderer timed out after {$timeout} seconds.");
            }

            if ($result->failed()) {
                $errorOutput = trim($result->errorOutput());

                return RenderResult::failure(
                    $errorOutput !== '' ? $errorOutput : "Renderer exited with code {$result->exitCode()}.",
                );
            }

            if (! File::exists($outputPngPath) || File::size($outputPngPath) === 0) {
                return RenderResult::failure('Renderer did not produce a PNG.');
            }

            return RenderResult::success(File::get($outputPngPath));
        } finally {
            File::deleteDirectory($workingDirectory);
        }
    }
}
