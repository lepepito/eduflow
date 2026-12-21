<?php

namespace App\Domain\Catalog\Enums;

/** Nature d'une leçon. */
enum LessonType: string
{
    case Text = 'text';
    case Video = 'video';
    case Document = 'document';
    case Quiz = 'quiz';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Texte',
            self::Video => 'Vidéo',
            self::Document => 'Document',
            self::Quiz => 'Quiz',
        };
    }
}
