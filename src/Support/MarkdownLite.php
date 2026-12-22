<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A small markdown renderer for our own docs (headings, paragraphs, lists, task items, tables, fenced code, bold,
 * inline code and http(s) links). Everything is escaped first; raw HTML in the source is never passed through.
 */
final class MarkdownLite
{
    public static function render(string $md): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $md) ?: [];
        $out = [];
        $st = ['para' => [], 'list' => '']; // list: '' | 'ul' | 'ol'
        $n = count($lines);
        for ($i = 0; $i < $n; $i++) {
            $line = $lines[$i];
            if (preg_match('/^```/', $line)) {
                self::flushPara($st, $out);
                self::closeList($st, $out);
                $code = [];
                for ($i++; $i < $n && !preg_match('/^```/', $lines[$i]); $i++) {
                    $code[] = $lines[$i];
                }
                $out[] = '<pre class="p-3 bg-light border rounded"><code>' . self::e(implode("\n", $code)) . '</code></pre>';
                continue;
            }
            if (trim($line) === '') {
                self::flushPara($st, $out);
                self::closeList($st, $out);
                continue;
            }
            if (preg_match('/^(#{1,6})\s+(.*)$/', $line, $m)) {
                self::flushPara($st, $out);
                self::closeList($st, $out);
                $lvl = strlen($m[1]);
                $id = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($m[2])), '-');
                $out[] = "<h{$lvl} id=\"" . self::e($id) . '">' . self::inline($m[2]) . "</h{$lvl}>";
                continue;
            }
            if (str_contains($line, '|') && isset($lines[$i + 1]) && preg_match('/^\s*\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)*\|?\s*$/', $lines[$i + 1])) {
                self::flushPara($st, $out);
                self::closeList($st, $out);
                $cells = fn(string $l): array => array_map('trim', explode('|', trim(trim($l), '|')));
                $html = '<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr>';
                foreach ($cells($line) as $c) {
                    $html .= '<th>' . self::inline($c) . '</th>';
                }
                $html .= '</tr></thead><tbody>';
                for ($i += 2; $i < $n && str_contains($lines[$i], '|') && trim($lines[$i]) !== ''; $i++) {
                    $html .= '<tr>';
                    foreach ($cells($lines[$i]) as $c) {
                        $html .= '<td>' . self::inline($c) . '</td>';
                    }
                    $html .= '</tr>';
                }
                $i--;
                $out[] = $html . '</tbody></table></div>';
                continue;
            }
            if (preg_match('/^\s*([-*]|\d+\.)\s+(.*)$/', $line, $m)) {
                self::flushPara($st, $out);
                $kind = ctype_digit($m[1][0]) ? 'ol' : 'ul';
                if ($st['list'] !== $kind) {
                    self::closeList($st, $out);
                    $out[] = "<{$kind}>";
                    $st['list'] = $kind;
                }
                $text = $m[2];
                $box = '';
                if (preg_match('/^\[( |x|X)\]\s+(.*)$/', $text, $t)) {
                    $box = '<span class="mr-1">' . ($t[1] === ' ' ? '&#9744;' : '&#9745;') . '</span>';
                    $text = $t[2];
                }
                $out[] = '<li>' . $box . self::inline($text) . '</li>';
                continue;
            }
            if ($st['list'] !== '' && preg_match('/^\s{2,}\S/', $line)) {
                $out[] = '<li class="list-unstyled">' . self::inline(trim($line)) . '</li>';
                continue;
            }
            self::closeList($st, $out);
            $st['para'][] = trim($line);
        }
        self::flushPara($st, $out);
        self::closeList($st, $out);
        return implode("\n", $out);
    }

    /** @param array{para: string[], list: string} $st @param string[] $out */
    private static function flushPara(array &$st, array &$out): void
    {
        if ($st['para'] !== []) {
            $out[] = '<p>' . self::inline(implode(' ', $st['para'])) . '</p>';
            $st['para'] = [];
        }
    }

    /** @param array{para: string[], list: string} $st @param string[] $out */
    private static function closeList(array &$st, array &$out): void
    {
        if ($st['list'] !== '') {
            $out[] = '</' . $st['list'] . '>';
            $st['list'] = '';
        }
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function inline(string $s): string
    {
        $codes = [];
        $s = (string)preg_replace_callback('/`([^`]+)`/', function (array $m) use (&$codes): string {
            $codes[] = '<code>' . self::e($m[1]) . '</code>';
            return "\x00C" . (count($codes) - 1) . "\x00";
        }, $s);
        $s = self::e($s);
        $s = (string)preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        $s = (string)preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function (array $m): string {
            $url = html_entity_decode($m[2], ENT_QUOTES);
            if (!preg_match('#^https?://#i', $url) && !str_starts_with($url, '#')) {
                return $m[1];
            }
            return '<a href="' . self::e($url) . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>';
        }, $s);
        return (string)preg_replace_callback('/\x00C(\d+)\x00/', fn(array $m): string => $codes[(int)$m[1]], $s);
    }
}
