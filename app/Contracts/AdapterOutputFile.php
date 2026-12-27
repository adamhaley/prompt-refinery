<?php

namespace App\Contracts;

final class AdapterOutputFile
{
    public function __construct(
        public readonly string $filename,
        public readonly string $mimeType,
        public readonly string $contents,
    ) {}
}
