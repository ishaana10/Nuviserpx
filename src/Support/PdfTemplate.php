<?php

declare(strict_types=1);

namespace App\Support;

/** The company's invoice/receipt template as the PDF code needs it: layout, PDF font, and RGB colours. */
final class PdfTemplate
{
    private const FONTS = ['sans-serif' => 'Helvetica', 'serif' => 'Times', 'monospace' => 'Courier'];

    /** @param array{0:int,1:int,2:int} $label @param array{0:int,1:int,2:int} $text @param array{0:int,1:int,2:int}|null $bg */
    private function __construct(
        public readonly string $layout,
        public readonly string $font,
        public readonly array $label,
        public readonly array $text,
        public readonly ?array $bg,
    ) {
    }

    /** @param array<string,mixed> $tmpl invoice_templates row (any missing or invalid value uses the default) */
    public static function from(array $tmpl): self
    {
        $family = InvoiceStyle::family($tmpl['font_family'] ?? '') ?? 'sans-serif';
        $bg = self::rgb($tmpl['bg_color'] ?? null);
        return new self(
            InvoiceStyle::layout($tmpl['template_name'] ?? '') ?? 'standard',
            self::FONTS[$family],
            self::rgb($tmpl['label_color'] ?? null) ?? [30, 58, 138],
            self::rgb($tmpl['font_color'] ?? null) ?? [51, 65, 85],
            ($bg === null || $bg === [255, 255, 255]) ? null : $bg,
        );
    }

    /** @return array{0:int,1:int,2:int}|null */
    private static function rgb(mixed $v): ?array
    {
        $c = InvoiceStyle::colour($v);
        if ($c === null) {
            return null;
        }
        $h = substr($c, 1);
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        return [(int)hexdec(substr($h, 0, 2)), (int)hexdec(substr($h, 2, 2)), (int)hexdec(substr($h, 4, 2))];
    }
}
