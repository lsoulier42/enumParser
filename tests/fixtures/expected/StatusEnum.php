<?php

namespace App\Enums;

use App\Helper;

enum StatusEnum: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case PENDING_2 = 'pending';

    public function trans(): string
    {
        return $this->value;
    }

    public static function all(): array
    {
        return self::cases();
    }

    public static function find(string $value): ?self
    {
        return self::tryFrom($value) ?? self::tryFrom($value);
    }

    public static function label(): string
    {
        return self::ACTIVE->value;
    }
}
