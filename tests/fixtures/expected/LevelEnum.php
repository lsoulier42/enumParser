<?php

enum LevelEnum: int
{
    case LOW = 1;
    case HIGH = 2;

    public static function byCode(int $code): ?self
    {
        return self::tryFrom($code);
    }
}
