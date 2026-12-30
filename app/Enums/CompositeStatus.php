<?php

namespace App\Enums;

enum CompositeStatus: string
{
    case Rendered = 'rendered';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Rendered => 'Rendered',
            self::Failed => 'Failed',
        };
    }
}
