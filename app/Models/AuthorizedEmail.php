<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AuthorizedEmail extends Model
{
    protected $fillable = [
        'email',
        'is_active',
    ];

    public static function allows(string $email): bool
    {
        return self::query()
            ->where('email', self::normalize($email))
            ->where('is_active', true)
            ->exists();
    }

    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }

    /**
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => self::normalize($value));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
