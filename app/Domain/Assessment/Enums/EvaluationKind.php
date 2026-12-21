<?php

namespace App\Domain\Assessment\Enums;

/** Nature d'une évaluation. */
enum EvaluationKind: string
{
    case Quiz = 'quiz';
    case Assignment = 'assignment';
    case Exam = 'exam';

    public function label(): string
    {
        return match ($this) {
            self::Quiz => 'Quiz',
            self::Assignment => 'Devoir',
            self::Exam => 'Examen',
        };
    }
}
