<?php

namespace App\Contracts;

final class PrimitiveContractResult
{
    /**
     * @param  list<string>  $failures
     * @param  list<string>  $appliedSteps
     */
    public function __construct(
        public readonly bool $passes,
        public readonly array $failures,
        public readonly string $contents,
        public readonly array $appliedSteps,
        public readonly ?int $width,
        public readonly ?int $height,
    ) {}
}
