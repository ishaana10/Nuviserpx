<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Reading ids and numbers out of a request.
 *
 * PHP turns any non-empty list into 1 when cast to a number, so `id[]=2` would silently act on record 1.
 * Input::int() gives 0 (no such record) for anything that is not a single value.
 */
final class Input
{
    public static function int(mixed $value): int
    {
        return is_scalar($value) ? (int)$value : 0;
    }
}
