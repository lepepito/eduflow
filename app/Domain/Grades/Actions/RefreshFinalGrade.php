<?php

namespace App\Domain\Grades\Actions;

use App\Domain\Catalog\Enums\AssessmentMode;
use App\Domain\Catalog\Models\Course;
use App\Domain\Certification\Actions\IssueCertificate;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Grades\Services\FinalGradeCalculator;
use App\Models\User;

/**
 * Met à jour la note finale d'un apprenant dès qu'une de ses composantes change.
 *
 * Cours à jury : la note finale est proposée, le jury la valide puis la publie.
 * Cours automatique (formation continue) : elle est publiée aussitôt, avec le certificat si elle suffit.
 */
final class RefreshFinalGrade
{
    public function __construct(
        private readonly FinalGradeCalculator $calculator,
        private readonly IssueCertificate $issueCertificate,
    ) {}

    public function __invoke(Course $course, User $user): ?Grade
    {
        $value = $this->calculator->compute($course, $user);
        $grade = Grade::firstOrNew(['user_id' => $user->id, 'course_id' => $course->id, 'evaluation_id' => null]);

        if ($grade->exists && $grade->isPublished()) {
            return $grade;
        }

        if ($value === null) {
            // Une composante a été ajoutée depuis : la moyenne provisoire n'a plus de sens.
            $grade->exists && $grade->delete();

            return null;
        }

        $isAutomatic = $course->assessment_mode === AssessmentMode::Automatic;
        $enrollment = $course->enrollments()->where('user_id', $user->id)->first();

        // Sans jury, on attend que toutes les leçons obligatoires soient terminées.
        if ($isAutomatic && $enrollment?->completed_at === null) {
            return null;
        }

        $grade->fill([
            'value' => $value,
            'status' => $isAutomatic ? GradeStatus::Published : GradeStatus::Draft,
            'published_at' => $isAutomatic ? now() : null,
        ])->save();

        if ($isAutomatic && $value >= (float) $course->pass_mark) {
            ($this->issueCertificate)($course, $user);
        }

        return $grade;
    }
}
