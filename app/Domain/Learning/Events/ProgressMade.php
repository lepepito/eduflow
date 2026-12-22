<?php

namespace App\Domain\Learning\Events;

use App\Domain\Catalog\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** Un apprenant vient de finir une leçon, de réussir un quiz, d'aider quelqu'un ou de suivre une classe. */
final class ProgressMade
{
    use Dispatchable;

    public function __construct(public readonly User $learner, public readonly Course $course) {}
}
