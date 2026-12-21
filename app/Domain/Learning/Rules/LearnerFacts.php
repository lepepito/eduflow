<?php

namespace App\Domain\Learning\Rules;

use Carbon\CarbonInterface;

/** Ce qu'une règle a besoin de savoir sur un apprenant. */
interface LearnerFacts
{
    public function hasCompletedLesson(string $lessonKey): bool;

    /** Meilleure note connue sur 20, ou null si l'apprenant n'en a pas encore. */
    public function bestScore(int $evaluationId): ?float;

    public function now(): CarbonInterface;
}
