<?php

namespace App\Services;

use App\Contracts\PrimitiveContractResult;
use App\Enums\BackgroundRule;
use App\Models\PrimitiveType;
use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

class PrimitiveContractService
{
    public const POST_PROCESSING_STEPS = ['optimize_svg' => 'Optimize SVG'];

    private const NON_DRAWN_ELEMENTS = ['defs', 'title', 'desc', 'metadata', 'style', 'linearGradient', 'radialGradient', 'clipPath', 'mask', 'filter', 'symbol', 'marker', 'pattern'];

    public function process(PrimitiveType $type, string $mimeType, string $contents): PrimitiveContractResult
    {
        $failures = [];
        $appliedSteps = [];

        foreach ($type->post_processing_steps ?? [] as $step) {
            if ($step === 'optimize_svg') {
                $contents = $this->optimizeSvg($contents);
                $appliedSteps[] = $step;

                continue;
            }

            $failures[] = 'Unknown post-processing step: '.$step;
        }

        $width = null;
        $height = null;
        $isSvg = $mimeType === 'image/svg+xml';
        $document = null;

        if (! in_array($mimeType, $type->allowed_mime_types ?? [], true)) {
            $failures[] = "MIME type {$mimeType} is not allowed.";
        }

        if ($isSvg) {
            $document = $this->loadSvg($contents);

            if ($document === null) {
                $failures[] = 'SVG is not well-formed XML with an <svg> root element.';
            } else {
                array_push($failures, ...$this->securityFailures($document));
                [$width, $height] = $this->svgDimensions($document);
            }
        } elseif (str_starts_with($mimeType, 'image/')) {
            $size = @getimagesizefromstring($contents);

            if ($size === false) {
                $failures[] = 'Image dimensions could not be read.';
            } else {
                $width = $size[0];
                $height = $size[1];
            }
        }

        array_push($failures, ...$this->dimensionFailures($type, $width, $height));

        if ($type->max_file_bytes !== null && strlen($contents) > $type->max_file_bytes) {
            $failures[] = 'File size '.strlen($contents)." bytes exceeds the maximum of {$type->max_file_bytes} bytes.";
        }

        if ($document !== null) {
            array_push($failures, ...$this->backgroundFailures($type, $document));
        }

        return new PrimitiveContractResult(
            passes: $failures === [],
            failures: $failures,
            contents: $contents,
            appliedSteps: $appliedSteps,
            width: $width,
            height: $height,
        );
    }

    private function loadSvg(string $contents): ?DOMDocument
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($contents, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || $document->documentElement === null || $document->documentElement->localName !== 'svg') {
            return null;
        }

        return $document;
    }

    private function optimizeSvg(string $contents): string
    {
        $document = new DOMDocument;
        $document->preserveWhiteSpace = false;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($contents, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || $document->documentElement === null) {
            return $contents;
        }

        $xpath = new DOMXPath($document);
        $remove = [];

        foreach ($xpath->query('//comment()') as $node) {
            $remove[] = $node;
        }

        foreach ($xpath->query('//*') as $element) {
            if ($element->localName === 'metadata' || in_array($element->prefix, ['sodipodi', 'inkscape'], true)) {
                $remove[] = $element;
            }
        }

        foreach ($xpath->query('//@*') as $attribute) {
            if (in_array($attribute->prefix, ['sodipodi', 'inkscape'], true)) {
                $remove[] = $attribute;
            }
        }

        foreach ($remove as $node) {
            $this->detach($node);
        }

        foreach ($xpath->query('//text()[not(normalize-space())]') as $text) {
            $this->detach($text);
        }

        $output = $document->saveXML($document->documentElement);

        return preg_replace('/\s+xmlns:(?:sodipodi|inkscape)="[^"]*"/', '', $output) ?? $output;
    }

    private function detach(DOMNode $node): void
    {
        if ($node instanceof DOMAttr) {
            $node->ownerElement?->removeAttributeNode($node);

            return;
        }

        $node->parentNode?->removeChild($node);
    }

    /**
     * @return list<string>
     */
    private function securityFailures(DOMDocument $document): array
    {
        $failures = [];
        $xpath = new DOMXPath($document);

        if ($xpath->query('//*[local-name()="script"]')->length > 0) {
            $failures[] = 'SVG must not contain <script> elements.';
        }

        $hasEventAttribute = false;
        $hasJavascriptHref = false;

        foreach ($xpath->query('//@*') as $attribute) {
            $name = strtolower($attribute->localName);

            if (str_starts_with($name, 'on')) {
                $hasEventAttribute = true;
            }

            if ($name === 'href' && str_starts_with(strtolower(preg_replace('/\s+/', '', $attribute->value) ?? ''), 'javascript:')) {
                $hasJavascriptHref = true;
            }
        }

        if ($hasEventAttribute) {
            $failures[] = 'SVG must not contain on* event attributes.';
        }

        if ($hasJavascriptHref) {
            $failures[] = 'SVG must not contain javascript: hrefs.';
        }

        return $failures;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function svgDimensions(DOMDocument $document): array
    {
        $root = $document->documentElement;
        $width = $this->parseLength($root->getAttribute('width'));
        $height = $this->parseLength($root->getAttribute('height'));
        $viewBox = $this->viewBox($root);

        if ($viewBox !== null) {
            $width ??= $viewBox[2];
            $height ??= $viewBox[3];
        }

        return [
            $width === null ? null : (int) round($width),
            $height === null ? null : (int) round($height),
        ];
    }

    private function parseLength(string $value): ?float
    {
        if (preg_match('/^\s*(\d+(?:\.\d+)?|\.\d+)\s*(?:px)?\s*$/i', $value, $matches) !== 1) {
            return null;
        }

        return (float) $matches[1];
    }

    /**
     * @return ?array{0: float, 1: float, 2: float, 3: float}
     */
    private function viewBox(DOMElement $root): ?array
    {
        $parts = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')));

        if ($parts === false || count($parts) !== 4 || array_filter($parts, 'is_numeric') !== $parts) {
            return null;
        }

        return [(float) $parts[0], (float) $parts[1], (float) $parts[2], (float) $parts[3]];
    }

    /**
     * @return list<string>
     */
    private function dimensionFailures(PrimitiveType $type, ?int $width, ?int $height): array
    {
        $failures = [];
        $needsDimensions = $type->min_width !== null || $type->max_width !== null
            || $type->min_height !== null || $type->max_height !== null || $type->aspect_ratio;

        if ($needsDimensions && ($width === null || $height === null)) {
            return ['Dimensions could not be determined.'];
        }

        if ($width !== null) {
            if ($type->min_width !== null && $width < $type->min_width) {
                $failures[] = "Width {$width}px is below the minimum of {$type->min_width}px.";
            }
            if ($type->max_width !== null && $width > $type->max_width) {
                $failures[] = "Width {$width}px exceeds the maximum of {$type->max_width}px.";
            }
        }

        if ($height !== null) {
            if ($type->min_height !== null && $height < $type->min_height) {
                $failures[] = "Height {$height}px is below the minimum of {$type->min_height}px.";
            }
            if ($type->max_height !== null && $height > $type->max_height) {
                $failures[] = "Height {$height}px exceeds the maximum of {$type->max_height}px.";
            }
        }

        if ($type->aspect_ratio && $width !== null && $height !== null) {
            $parts = explode(':', $type->aspect_ratio);

            if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1]) && (float) $parts[1] > 0 && $height > 0) {
                $expected = (float) $parts[0] / (float) $parts[1];
                $actual = $width / $height;

                if (abs($actual - $expected) / $expected > 0.01) {
                    $failures[] = "Aspect ratio {$width}:{$height} does not match the required {$type->aspect_ratio}.";
                }
            }
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function backgroundFailures(PrimitiveType $type, DOMDocument $document): array
    {
        $rule = $type->background_rule;

        if ($rule === null || $rule === BackgroundRule::Any) {
            return [];
        }

        $hasBackground = $this->hasFullBackgroundRect($document->documentElement);

        if ($rule === BackgroundRule::Transparent && $hasBackground) {
            return ['SVG must have a transparent background but its first shape is a full-canvas rect.'];
        }

        if ($rule === BackgroundRule::Opaque && ! $hasBackground) {
            return ['SVG must have an opaque background but has no full-canvas background rect.'];
        }

        return [];
    }

    private function hasFullBackgroundRect(DOMElement $root): bool
    {
        $first = null;

        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement && ! in_array($child->localName, self::NON_DRAWN_ELEMENTS, true)) {
                $first = $child;
                break;
            }
        }

        if ($first === null || $first->localName !== 'rect') {
            return false;
        }

        $viewBox = $this->viewBox($root);
        $x = $this->parseLength($first->getAttribute('x')) ?? 0.0;
        $y = $this->parseLength($first->getAttribute('y')) ?? 0.0;
        $rectWidth = $this->coverage($first->getAttribute('width'));
        $rectHeight = $this->coverage($first->getAttribute('height'));

        if ($viewBox === null) {
            $viewBox = [0.0, 0.0, $this->parseLength($root->getAttribute('width')) ?? 0.0, $this->parseLength($root->getAttribute('height')) ?? 0.0];
        }

        $coversWidth = $rectWidth === 'full' || ($rectWidth !== null && $x <= $viewBox[0] + 0.01 && $x + $rectWidth >= $viewBox[0] + $viewBox[2] - 0.01);
        $coversHeight = $rectHeight === 'full' || ($rectHeight !== null && $y <= $viewBox[1] + 0.01 && $y + $rectHeight >= $viewBox[1] + $viewBox[3] - 0.01);

        return $coversWidth && $coversHeight && $viewBox[2] > 0 && $viewBox[3] > 0;
    }

    private function coverage(string $value): float|string|null
    {
        if (trim($value) === '100%') {
            return 'full';
        }

        return $this->parseLength($value);
    }
}
