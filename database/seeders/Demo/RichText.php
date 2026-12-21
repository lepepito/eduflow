<?php

namespace Database\Seeders\Demo;

/**
 * Convertit un texte écrit en Markdown simple vers le format de l'éditeur (document TipTap).
 * Reconnaît titres, listes, citations, code, gras, liens et formules ($…$ et $$…$$).
 */
final class RichText
{
    /** @return array<string, mixed> */
    public static function toDocument(string $markdown): array
    {
        $blocks = [];
        $lines = explode("\n", trim($markdown));

        for ($i = 0; $i < count($lines); $i++) {
            $line = $lines[$i];

            if (trim($line) === '') {
                continue;
            }

            if (str_starts_with($line, '```')) {
                $code = [];
                while (! str_starts_with($lines[++$i], '```')) {
                    $code[] = $lines[$i];
                }
                $blocks[] = ['type' => 'codeBlock', 'attrs' => ['language' => substr($line, 3) ?: null], 'content' => [self::text(implode("\n", $code))]];
            } elseif (preg_match('/^(#{2,3}) (.+)$/', $line, $m)) {
                $blocks[] = ['type' => 'heading', 'attrs' => ['level' => strlen($m[1])], 'content' => self::inline($m[2])];
            } elseif (preg_match('/^\$\$(.+)\$\$$/', $line, $m)) {
                $blocks[] = ['type' => 'blockMath', 'attrs' => ['latex' => $m[1]]];
            } elseif (preg_match('/^(- |\d+\. )/', $line, $m)) {
                $isOrdered = $m[1] !== '- ';
                $items = [];
                while (isset($lines[$i]) && preg_match($isOrdered ? '/^\d+\. (.+)$/' : '/^- (.+)$/', $lines[$i], $item)) {
                    $items[] = ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => self::inline($item[1])]]];
                    $i++;
                }
                $i--;
                $blocks[] = ['type' => $isOrdered ? 'orderedList' : 'bulletList', 'content' => $items];
            } elseif (str_starts_with($line, '> ')) {
                $blocks[] = ['type' => 'blockquote', 'content' => [['type' => 'paragraph', 'content' => self::inline(substr($line, 2))]]];
            } else {
                $blocks[] = ['type' => 'paragraph', 'content' => self::inline($line)];
            }
        }

        return ['type' => 'doc', 'content' => $blocks];
    }

    /** @return list<array<string, mixed>> */
    private static function inline(string $text): array
    {
        $parts = preg_split('/(\*\*.+?\*\*|\*[^*\s][^*]*\*|`.+?`|\$.+?\$|\[.+?\]\(.+?\))/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];

        return array_map(fn (string $part) => match (true) {
            preg_match('/^\*\*(.+)\*\*$/', $part, $m) === 1 => self::text($m[1], [['type' => 'bold']]),
            preg_match('/^\*(.+)\*$/', $part, $m) === 1 => self::text($m[1], [['type' => 'italic']]),
            preg_match('/^`(.+)`$/', $part, $m) === 1 => self::text($m[1], [['type' => 'code']]),
            preg_match('/^\$(.+)\$$/', $part, $m) === 1 => ['type' => 'inlineMath', 'attrs' => ['latex' => $m[1]]],
            preg_match('/^\[(.+)\]\((.+)\)$/', $part, $m) === 1 => self::text($m[1], [['type' => 'link', 'attrs' => ['href' => $m[2], 'target' => '_blank']]]),
            default => self::text($part),
        }, $parts);
    }

    /**
     * @param  list<array<string, mixed>>  $marks
     * @return array<string, mixed>
     */
    private static function text(string $text, array $marks = []): array
    {
        return array_filter(['type' => 'text', 'text' => $text, 'marks' => $marks]);
    }
}
