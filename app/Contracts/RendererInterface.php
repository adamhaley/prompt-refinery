<?php

namespace App\Contracts;

interface RendererInterface
{
    /**
     * Render the given HTML document to a PNG image of the given viewport size.
     */
    public function render(string $html, int $width, int $height): RenderResult;
}
