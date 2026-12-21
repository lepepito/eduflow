<?php

namespace App\Domain\Assessment\Events;

use App\Domain\Assessment\Models\Attempt;
use Illuminate\Foundation\Events\Dispatchable;

/** Toutes les questions d'une copie sont notées. */
final class AttemptGraded
{
    use Dispatchable;

    public function __construct(public readonly Attempt $attempt) {}
}
