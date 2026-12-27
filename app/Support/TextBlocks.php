<?php

namespace App\Support;

/** Splits the plain text of a page into headings, paragraphs and lists, so that a designed page can show it. */
class TextBlocks
{
    /** @return list<array{type: 'heading'|'paragraph'|'list', text: string, items: list<string>}> */
    public static function parse(?string $text): array
    {
        $blocks = [];

        foreach (preg_split('/\R/', trim((string) $text)) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (preg_match('/^(?:✔|✓|•|[-*])\s*(.+)$/u', $line, $item)) {
                if ($blocks === [] || end($blocks)['type'] !== 'list') {
                    $blocks[] = ['type' => 'list', 'text' => '', 'items' => []];
                }
                $blocks[array_key_last($blocks)]['items'][] = $item[1];
            } else {
                // "OUR PROMISE TO YOU:" is a heading, a full sentence in capitals is not.
                $heading = mb_strlen($line) <= 60 && mb_strtoupper($line) === $line && preg_match('/\p{L}/u', $line);
                $blocks[] = ['type' => $heading ? 'heading' : 'paragraph', 'text' => $line, 'items' => []];
            }
        }

        return $blocks;
    }
}
