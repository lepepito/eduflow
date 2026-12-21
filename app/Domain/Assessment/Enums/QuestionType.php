<?php

namespace App\Domain\Assessment\Enums;

/** Les huit types de questions du cahier des charges (C1). */
enum QuestionType: string
{
    case Single = 'single';
    case Multiple = 'multiple';
    case TrueFalse = 'true_false';
    case Cloze = 'cloze';
    case Matching = 'matching';
    case Open = 'open';
    case Code = 'code';
    case File = 'file';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Choix unique',
            self::Multiple => 'Choix multiple',
            self::TrueFalse => 'Vrai ou faux',
            self::Cloze => 'Texte à trous',
            self::Matching => 'Appariement',
            self::Open => 'Réponse libre',
            self::Code => 'Code',
            self::File => 'Dépôt de fichier',
        };
    }

    /** Les questions fermées sont corrigées automatiquement, les autres par un correcteur (C7). */
    public function isAutoGraded(): bool
    {
        return ! in_array($this, [self::Open, self::Code, self::File], true);
    }
}
