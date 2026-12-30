<?php

namespace App\Services;

use App\Actions\StoreArtifactAction;
use App\Contracts\RendererInterface;
use App\Enums\CompositeStatus;
use App\Models\Adapter;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\PromptVersion;
use App\Models\TestRun;
use Illuminate\Validation\ValidationException;

class CompositeRunService
{
    public const NO_LAYOUT_MESSAGE = 'Adapter returned no HTML layout.';

    public function __construct(
        private LayoutSlotService $layoutSlots,
        private AdapterExecutor $executor,
        private RendererInterface $renderer,
        private StoreArtifactAction $storeArtifact,
    ) {}

    /**
     * Run the layout prompt through a coding adapter, fill the returned layout
     * with the bound primitives and values, and render it to a PNG.
     *
     * @param  array<string, int|string|Primitive>  $bindings  Primitive (or primitive id) per slot name.
     * @param  array<string, string>  $values
     *
     * @throws ValidationException when a slot is unbound, mistyped or bound to an inactive primitive.
     */
    public function run(
        Adapter $adapter,
        PromptVersion $layoutVersion,
        array $bindings,
        array $values,
        int $userId,
        int $width = 1200,
        int $height = 630,
    ): Composite {
        $template = (string) $layoutVersion->user_prompt_template;
        $primitives = $this->resolvePrimitives($bindings);
        $failures = $this->layoutSlots->bindingFailures($this->layoutSlots->slots($template), $primitives);

        if ($failures !== []) {
            throw ValidationException::withMessages(['bindings' => $failures]);
        }

        $testRun = $this->executor->runWithUserPrompt(
            $adapter,
            $layoutVersion,
            $this->layoutSlots->renderPrompt($template, $values),
            $userId,
        );

        $composite = new Composite([
            'test_run_id' => $testRun->id,
            'layout_prompt_version_id' => $layoutVersion->id,
            'bindings' => array_map(fn (Primitive $primitive): int => $primitive->id, $primitives),
            'values' => $values,
            'width' => $width,
            'height' => $height,
            'created_by' => $userId,
        ]);

        $layoutCode = $this->layoutCode($testRun);

        if ($layoutCode === null) {
            return $this->fail($composite, self::NO_LAYOUT_MESSAGE);
        }

        $composite->layout_artifact_id = ($this->storeArtifact)($testRun, 'layout.html', 'text/html', $layoutCode)->id;

        try {
            $html = $this->layoutSlots->fillLayout($layoutCode, $primitives, $values);
            $result = $this->renderer->render($html, $width, $height);
        } catch (\Throwable $e) {
            report($e);

            return $this->fail($composite, $e->getMessage());
        }

        if (! $result->succeeded || $result->png === null) {
            return $this->fail($composite, $result->errorMessage ?? 'Render failed.');
        }

        $composite->render_artifact_id = ($this->storeArtifact)($testRun, 'render.png', 'image/png', $result->png)->id;
        $composite->status = CompositeStatus::Rendered;
        $composite->save();

        return $composite;
    }

    /**
     * Re-render a composite's stored layout with different primitives and values.
     * No adapter is called: the new composite reuses the original test run and layout.
     *
     * @param  array<string, int|string|Primitive>  $bindings
     * @param  array<string, string>  $values
     *
     * @throws ValidationException when a slot is unbound, mistyped or bound to an inactive primitive.
     */
    public function rerender(Composite $composite, array $bindings, array $values, int $userId): Composite
    {
        $template = (string) $composite->layoutPromptVersion?->user_prompt_template;
        $primitives = $this->resolvePrimitives($bindings);
        $failures = $this->layoutSlots->bindingFailures($this->layoutSlots->slots($template), $primitives);

        if ($failures !== []) {
            throw ValidationException::withMessages(['bindings' => $failures]);
        }

        $child = new Composite([
            'test_run_id' => $composite->test_run_id,
            'layout_prompt_version_id' => $composite->layout_prompt_version_id,
            'layout_artifact_id' => $composite->layout_artifact_id,
            'parent_composite_id' => $composite->id,
            'bindings' => array_map(fn (Primitive $primitive): int => $primitive->id, $primitives),
            'values' => $values,
            'width' => $composite->width,
            'height' => $composite->height,
            'created_by' => $userId,
        ]);

        try {
            $layoutCode = $composite->layoutArtifact?->contents();

            if ($layoutCode === null || trim($layoutCode) === '') {
                return $this->fail($child, self::NO_LAYOUT_MESSAGE);
            }

            $html = $this->layoutSlots->fillLayout($layoutCode, $primitives, $values);
            $result = $this->renderer->render($html, $composite->width, $composite->height);
        } catch (\Throwable $e) {
            report($e);

            return $this->fail($child, $e->getMessage());
        }

        if (! $result->succeeded || $result->png === null) {
            return $this->fail($child, $result->errorMessage ?? 'Render failed.');
        }

        $child->render_artifact_id = ($this->storeArtifact)($composite->testRun, 'render.png', 'image/png', $result->png)->id;
        $child->status = CompositeStatus::Rendered;
        $child->save();

        return $child;
    }

    /**
     * @param  array<string, int|string|Primitive>  $bindings
     * @return array<string, Primitive>
     */
    private function resolvePrimitives(array $bindings): array
    {
        $ids = array_filter($bindings, fn (mixed $binding): bool => ! $binding instanceof Primitive);

        $found = Primitive::query()
            ->with(['primitiveType', 'artifact'])
            ->whereIn('id', array_values($ids))
            ->get()
            ->keyBy('id');

        $primitives = [];

        foreach ($bindings as $slot => $binding) {
            $primitive = $binding instanceof Primitive ? $binding : $found->get($binding);

            if ($primitive instanceof Primitive) {
                $primitives[$slot] = $primitive;
            }
        }

        return $primitives;
    }

    private function layoutCode(TestRun $testRun): ?string
    {
        $artifact = $testRun->artifacts()->where('mime_type', 'text/html')->oldest('id')->first();

        if ($artifact !== null) {
            $contents = $artifact->contents();

            if (trim((string) $contents) !== '') {
                return $contents;
            }
        }

        if (preg_match('/```html[^\n]*\n(.*?)```/s', (string) $testRun->normalized_output, $match) && trim($match[1]) !== '') {
            return $match[1];
        }

        return null;
    }

    private function fail(Composite $composite, string $errorMessage): Composite
    {
        $composite->status = CompositeStatus::Failed;
        $composite->error_message = $errorMessage;
        $composite->save();

        return $composite;
    }
}
