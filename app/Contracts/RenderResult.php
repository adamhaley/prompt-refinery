<?php

namespace App\Contracts;

final readonly class RenderResult
{
    public function __construct(
        public bool $succeeded,
        public ?string $png,
        public ?string $errorMessage,
    ) {}

    public static function success(string $png): self
    {
        return new self(
            succeeded: true,
            png: $png,
            errorMessage: null,
        );
    }

    public static function failure(string $errorMessage): self
    {
        return new self(
            succeeded: false,
            png: null,
            errorMessage: $errorMessage,
        );
    }
}
