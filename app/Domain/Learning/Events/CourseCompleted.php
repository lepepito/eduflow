<?php

namespace App\Domain\Learning\Events;

use App\Domain\Catalog\Models\Enrollment;
use Illuminate\Foundation\Events\Dispatchable;

/** Un apprenant vient de terminer toutes les leçons obligatoires d'un cours. */
final class CourseCompleted
{
    use Dispatchable;

    public function __construct(public readonly Enrollment $enrollment) {}
}
