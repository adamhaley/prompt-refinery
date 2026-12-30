<?php

namespace App\Enums;

enum CompositeStatus: string
{
    case Pending = 'pending';
    case Rendered = 'rendered';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Rendered => 'Rendered',
            self::Failed => 'Failed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Rendered => 'success',
            self::Failed => 'danger',
        };
    }
}
