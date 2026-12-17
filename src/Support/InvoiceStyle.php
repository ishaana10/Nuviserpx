<?php

declare(strict_types=1);

namespace App\Support;

/** The few look-and-feel choices an invoice template offers, kept to plain colours, three font families and four layouts. */
final class InvoiceStyle
{
    public const LAYOUTS = ['standard', 'spreadsheet', 'continental', 'compact'];
    public const FAMILIES = ['sans-serif', 'serif', 'monospace'];

    /** A #rgb or #rrggbb colour, lower-cased, or null when the text is anything else. */
    public static function colour(mixed $v): ?string
    {
        if (!is_scalar($v)) {
            return null;
        }
        $v = strtolower(trim((string)$v));
        return preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $v) ? $v : null;
    }

    public static function family(mixed $v): ?string
    {
        if (!is_scalar($v)) {
            return null;
        }
        $v = strtolower(trim((string)$v));
        return in_array($v, self::FAMILIES, true) ? $v : null;
    }

    public static function layout(mixed $v): ?string
    {
        if (!is_scalar($v)) {
            return null;
        }
        $v = strtolower(trim((string)$v));
        return in_array($v, self::LAYOUTS, true) ? $v : null;
    }
}
