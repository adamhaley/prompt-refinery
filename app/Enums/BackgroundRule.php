<?php

namespace App\Enums;

enum BackgroundRule: string
{
    case Any = 'any';
    case Transparent = 'transparent';
    case Opaque = 'opaque';

    public function label(): string
    {
        return match ($this) {
            self::Any => 'Any',
            self::Transparent => 'Transparent',
            self::Opaque => 'Opaque',
        };
    }
}
