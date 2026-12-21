<?php

namespace App\Domain\Assessment\Actions;

use App\Domain\Assessment\Models\Attempt;
use Illuminate\Database\Eloquent\Builder;

/**
 * Remet les copies dont l'échéance et le délai hors ligne sont passés. Lancée chaque minute par
 * le planificateur, et à l'ouverture des écrans qui en dépendent.
 */
final class CloseExpiredAttempts
{
    public function __construct(private readonly SubmitAttempt $submit) {}

    /** @param (callable(Builder<Attempt>): mixed)|null $only */
    public function __invoke(?callable $only = null): int
    {
        $query = Attempt::expired();

        if ($only !== null) {
            $only($query);
        }

        return $query->get()->each(fn (Attempt $attempt) => ($this->submit)($attempt, SubmitAttempt::BY_TIMER))->count();
    }
}
