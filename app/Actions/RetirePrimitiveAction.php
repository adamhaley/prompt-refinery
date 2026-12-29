<?php

namespace App\Actions;

use App\Enums\PrimitiveStatus;
use App\Models\Primitive;

class RetirePrimitiveAction
{
    public function __invoke(Primitive $primitive): Primitive
    {
        $primitive->update([
            'status' => PrimitiveStatus::Retired,
            'retired_at' => now(),
        ]);

        return $primitive->fresh();
    }
}
