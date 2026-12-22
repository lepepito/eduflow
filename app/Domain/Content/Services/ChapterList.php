<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Models\VideoChapter;

/** Chapitres d'une vidéo écrits comme on les note : une ligne par chapitre, « 1:25 Titre » (B4). */
final class ChapterList
{
    /** @return list<array{at_seconds: int, title: string}> */
    public static function parse(string $text): array
    {
        $chapters = [];

        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            if (preg_match('/^\s*(?:(\d+):)?(\d{1,2}):(\d{2})\s+(.+?)\s*$/u', $line, $m) === 1) {
                $chapters[] = ['at_seconds' => (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3], 'title' => mb_substr($m[4], 0, 200)];
            }
        }

        usort($chapters, fn (array $a, array $b) => $a['at_seconds'] <=> $b['at_seconds']);

        return $chapters;
    }

    /** @param iterable<VideoChapter> $chapters */
    public static function format(iterable $chapters): string
    {
        $lines = [];

        foreach ($chapters as $chapter) {
            $seconds = $chapter->at_seconds;
            $lines[] = ($seconds >= 3600 ? intdiv($seconds, 3600).':'.sprintf('%02d', intdiv($seconds % 3600, 60)) : intdiv($seconds, 60))
                .sprintf(':%02d ', $seconds % 60).$chapter->title;
        }

        return implode("\n", $lines);
    }
}
