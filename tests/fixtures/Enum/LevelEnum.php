<?php

class LevelEnum extends BaseEnum
{
    public const LOW = 1;
    public const HIGH = 2;

    public static function byCode(int $code): ?self
    {
        return self::byValue($code);
    }
}
