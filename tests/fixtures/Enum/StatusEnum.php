<?php

namespace App\Enums;

use Zel3s\Enum\BaseEnum;
use App\Helper;

/**
 * Statuts possibles.
 */
class StatusEnum extends BaseEnum
{
    public const ACTIVE = 'active';
    public const INACTIVE = 'inactive';
    public const PENDING_2 = 'pending';

    public function __toString(): string
    {
        return $this->getValue();
    }

    public static function all(): array
    {
        return self::getAll();
    }

    public static function find(string $value): ?self
    {
        return self::byValue($value) ?? self::byValue($value);
    }

    public static function label(): string
    {
        return self::ACTIVE()->getValue();
    }
}
