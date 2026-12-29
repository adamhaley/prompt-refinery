<?php

namespace App\Services;

use App\Enums\PrimitiveStatus;
use App\Models\Primitive;
use App\Models\PrimitiveType;

class LayoutSlotService
{
    private const SLOT_PATTERN = '/\{\{([a-z][a-z0-9_]*)(?::([a-z0-9][a-z0-9_-]*))?\}\}/';

    private const FILL_PATTERN = '/\{\{([a-z][a-z0-9_]*)(\.url)?\}\}/';

    /**
     * @return list<array{name: string, primitive_type_slug: string}>
     */
    public function slots(string $template): array
    {
        preg_match_all(self::SLOT_PATTERN, $template, $matches, PREG_SET_ORDER);

        $slots = [];

        foreach ($matches as $match) {
            if (($match[2] ?? '') === '') {
                continue;
            }

            $slots[$match[1].':'.$match[2]] = [
                'name' => $match[1],
                'primitive_type_slug' => $match[2],
            ];
        }

        return array_values($slots);
    }

    /**
     * @return list<string>
     */
    public function valueNames(string $template): array
    {
        preg_match_all(self::SLOT_PATTERN, $template, $matches, PREG_SET_ORDER);

        $names = [];

        foreach ($matches as $match) {
            if (($match[2] ?? '') === '') {
                $names[$match[1]] = $match[1];
            }
        }

        return array_values($names);
    }

    /**
     * @param  array<string, string>  $values
     */
    public function renderPrompt(string $template, array $values): string
    {
        $slots = $this->slots($template);

        $rendered = preg_replace_callback(
            self::SLOT_PATTERN,
            function (array $match) use ($values): string {
                if (($match[2] ?? '') !== '') {
                    return '{{'.$match[1].'}}';
                }

                return array_key_exists($match[1], $values) ? (string) $values[$match[1]] : $match[0];
            },
            $template,
        );

        if ($slots === []) {
            return $rendered;
        }

        $typeNames = PrimitiveType::query()
            ->whereIn('slug', array_column($slots, 'primitive_type_slug'))
            ->pluck('name', 'slug');

        $lines = array_map(
            fn (array $slot): string => '- {{'.$slot['name'].'}} ('.($typeNames[$slot['primitive_type_slug']] ?? $slot['primitive_type_slug']).')',
            $slots,
        );

        return $rendered."\n\nPrimitive slots: write each literal token below exactly where that primitive goes; it is replaced with the primitive at render time.\n".implode("\n", $lines);
    }

    /**
     * @param  list<array{name: string, primitive_type_slug: string}>  $slots
     * @param  array<string, Primitive>  $bindings
     * @return list<string>
     */
    public function bindingFailures(array $slots, array $bindings): array
    {
        $failures = [];

        foreach ($slots as $slot) {
            $name = $slot['name'];
            $primitive = $bindings[$name] ?? null;

            if (! $primitive instanceof Primitive) {
                $failures[] = "Slot {$name} has no primitive bound.";

                continue;
            }

            if ($primitive->primitiveType?->slug !== $slot['primitive_type_slug']) {
                $failures[] = "Slot {$name} needs a {$slot['primitive_type_slug']} primitive.";

                continue;
            }

            if ($primitive->status !== PrimitiveStatus::Active) {
                $failures[] = "Slot {$name} is bound to a primitive that is not active.";
            }
        }

        return $failures;
    }

    /**
     * @param  array<string, Primitive>  $bindings
     * @param  array<string, string>  $values
     */
    public function fillLayout(string $layoutCode, array $bindings, array $values): string
    {
        return preg_replace_callback(
            self::FILL_PATTERN,
            function (array $match) use ($bindings, $values): string {
                $name = $match[1];
                $wantsUrl = ($match[2] ?? '') !== '';
                $primitive = $bindings[$name] ?? null;

                if ($primitive instanceof Primitive) {
                    $artifact = $primitive->artifact;
                    $mime = $artifact->mime_type;

                    if ($wantsUrl) {
                        return 'data:'.$mime.';base64,'.base64_encode($artifact->contents());
                    }

                    if ($mime === 'image/svg+xml') {
                        return trim(preg_replace('/^\s*<\?xml.*?\?>/s', '', $artifact->contents()));
                    }

                    return '<img src="data:'.$mime.';base64,'.base64_encode($artifact->contents()).'">';
                }

                if (! $wantsUrl && array_key_exists($name, $values)) {
                    return e((string) $values[$name]);
                }

                return $match[0];
            },
            $layoutCode,
        );
    }
}
