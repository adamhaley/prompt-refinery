<?php

namespace App\Enums;

enum PromptKind: string
{
    case Generation = 'generation';
    case StyleSpec = 'style_spec';

    public function label(): string
    {
        return match ($this) {
            self::Generation => 'Generation',
            self::StyleSpec => 'Style Spec',
        };
    }
}
