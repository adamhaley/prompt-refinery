<?php

namespace Tests\Feature\Services;

use App\Enums\BackgroundRule;
use App\Models\PrimitiveType;
use App\Services\PrimitiveContractService;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(PrimitiveContractService::class)]
class PrimitiveContractServiceTest extends TestCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="50" viewBox="0 0 100 50"><circle cx="5" cy="5" r="5"/></svg>';

    private const BG_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 50"><rect width="100" height="50" fill="#fff"/><circle cx="5" cy="5" r="5"/></svg>';

    /**
     * @return Generator<string, array{array<string, mixed>, string, string, bool, string|null}>
     */
    public static function contractCases(): Generator
    {
        $svg = 'image/svg+xml';

        yield 'mime allowed passes' => [['allowed_mime_types' => [$svg]], $svg, self::SVG, true, null];
        yield 'mime not allowed fails' => [['allowed_mime_types' => ['image/png']], $svg, self::SVG, false, 'not allowed'];
        yield 'well-formed svg passes' => [['allowed_mime_types' => [$svg]], $svg, self::SVG, true, null];
        yield 'malformed xml fails' => [['allowed_mime_types' => [$svg]], $svg, '<svg><g></svg>', false, 'well-formed'];
        yield 'non-svg root fails' => [['allowed_mime_types' => [$svg]], $svg, '<html/>', false, '<svg> root'];
        yield 'script element fails' => [['allowed_mime_types' => [$svg]], $svg, '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><script>alert(1)</script></svg>', false, '<script>'];
        yield 'event attribute fails' => [['allowed_mime_types' => [$svg]], $svg, '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1" onload="x()"/>', false, 'event attributes'];
        yield 'javascript href fails' => [['allowed_mime_types' => [$svg]], $svg, '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="1" height="1"><a xlink:href="javascript:alert(1)"/></svg>', false, 'javascript:'];
        yield 'width within range passes' => [['allowed_mime_types' => [$svg], 'min_width' => 50, 'max_width' => 200], $svg, self::SVG, true, null];
        yield 'width below min fails' => [['allowed_mime_types' => [$svg], 'min_width' => 150], $svg, self::SVG, false, 'Width'];
        yield 'width above max fails' => [['allowed_mime_types' => [$svg], 'max_width' => 50], $svg, self::SVG, false, 'Width'];
        yield 'height within range passes' => [['allowed_mime_types' => [$svg], 'min_height' => 10, 'max_height' => 60], $svg, self::SVG, true, null];
        yield 'height below min fails' => [['allowed_mime_types' => [$svg], 'min_height' => 80], $svg, self::SVG, false, 'Height'];
        yield 'height above max fails' => [['allowed_mime_types' => [$svg], 'max_height' => 20], $svg, self::SVG, false, 'Height'];
        yield 'viewBox fallback passes' => [['allowed_mime_types' => [$svg], 'max_width' => 100, 'min_height' => 50], $svg, self::BG_SVG, true, null];
        yield 'aspect ratio matches passes' => [['allowed_mime_types' => [$svg], 'aspect_ratio' => '2:1'], $svg, self::SVG, true, null];
        yield 'aspect ratio mismatch fails' => [['allowed_mime_types' => [$svg], 'aspect_ratio' => '1:1'], $svg, self::SVG, false, 'Aspect ratio'];
        yield 'file size within limit passes' => [['allowed_mime_types' => [$svg], 'max_file_bytes' => 1000], $svg, self::SVG, true, null];
        yield 'file size over limit fails' => [['allowed_mime_types' => [$svg], 'max_file_bytes' => 10], $svg, self::SVG, false, 'File size'];
        yield 'transparent without background passes' => [['allowed_mime_types' => [$svg], 'background_rule' => BackgroundRule::Transparent], $svg, self::SVG, true, null];
        yield 'transparent with background fails' => [['allowed_mime_types' => [$svg], 'background_rule' => BackgroundRule::Transparent], $svg, self::BG_SVG, false, 'transparent'];
        yield 'opaque with background passes' => [['allowed_mime_types' => [$svg], 'background_rule' => BackgroundRule::Opaque], $svg, self::BG_SVG, true, null];
        yield 'opaque without background fails' => [['allowed_mime_types' => [$svg], 'background_rule' => BackgroundRule::Opaque], $svg, self::SVG, false, 'opaque'];
        yield 'any background skips check' => [['allowed_mime_types' => [$svg], 'background_rule' => BackgroundRule::Any], $svg, self::BG_SVG, true, null];
        yield 'unknown step fails' => [['allowed_mime_types' => [$svg], 'post_processing_steps' => ['bogus']], $svg, self::SVG, false, 'Unknown post-processing step: bogus'];
        yield 'raster image passes' => [['allowed_mime_types' => ['image/png'], 'min_width' => 1, 'max_width' => 1], 'image/png', self::png(), true, null];
        yield 'raster too wide fails' => [['allowed_mime_types' => ['image/png'], 'max_width' => 0], 'image/png', self::png(), false, 'Width'];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[Test]
    #[DataProvider('contractCases')]
    public function it_checks_contract_rules(array $attributes, string $mime, string $contents, bool $passes, ?string $failure): void
    {
        $result = (new PrimitiveContractService)->process(new PrimitiveType($attributes), $mime, $contents);

        $this->assertSame($passes, $result->passes, implode('; ', $result->failures));

        if ($failure !== null) {
            $this->assertStringContainsString($failure, implode('; ', $result->failures));
        }
    }

    #[Test]
    public function it_reports_dimensions(): void
    {
        $type = new PrimitiveType(['allowed_mime_types' => ['image/svg+xml']]);

        $result = (new PrimitiveContractService)->process($type, 'image/svg+xml', self::BG_SVG);

        $this->assertSame(100, $result->width);
        $this->assertSame(50, $result->height);
    }

    #[Test]
    public function optimize_step_strips_comments_and_metadata(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape" xmlns:sodipodi="http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd" width="10" height="10" inkscape:version="1.0">'
            ."\n  <!-- hello -->\n  <metadata><x/></metadata>\n  <sodipodi:namedview id=\"nv\"/>\n  <circle cx=\"5\" cy=\"5\" r=\"5\" inkscape:label=\"c\"/>\n</svg>";
        $type = new PrimitiveType(['allowed_mime_types' => ['image/svg+xml'], 'post_processing_steps' => ['optimize_svg']]);

        $result = (new PrimitiveContractService)->process($type, 'image/svg+xml', $svg);

        $this->assertTrue($result->passes, implode('; ', $result->failures));
        $this->assertSame(['optimize_svg'], $result->appliedSteps);
        $this->assertStringNotContainsString('hello', $result->contents);
        $this->assertStringNotContainsString('metadata', $result->contents);
        $this->assertStringNotContainsString('inkscape', $result->contents);
        $this->assertStringNotContainsString('sodipodi', $result->contents);
        $this->assertStringNotContainsString("\n", $result->contents);
        $this->assertStringContainsString('<circle cx="5" cy="5" r="5"/>', $result->contents);
    }

    private static function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }
}
