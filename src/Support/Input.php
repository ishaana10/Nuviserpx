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

    /**
     * A selection of record ids (a list of checkboxes): only whole numbers above zero are kept, and anything else
     * (a nested list, text, 0) is dropped instead of being read as 1.
     *
     * @return list<int>
     */
    public static function ids(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }
        $out = [];
        foreach ($values as $v) {
            if ((is_int($v) || (is_string($v) && ctype_digit($v))) && (int)$v > 0) {
                $out[(int)$v] = (int)$v;
            }
        }
        return array_values($out);
    }
}
