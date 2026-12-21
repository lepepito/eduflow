<?php

namespace App\Domain\Grades\Actions;

use App\Domain\Catalog\Models\Course;
use App\Domain\Certification\Actions\IssueCertificate;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use App\Models\User;

/**
 * Publie les notes validées. À partir de là, elles ne changent plus que par rectification tracée.
 * Publier les notes finales délivre les certificats des apprenants reçus.
 */
final class PublishGrades
{
    public function __construct(
        private readonly RefreshFinalGrade $refreshFinal,
        private readonly IssueCertificate $issueCertificate,
    ) {}

    public function __invoke(Course $course, ?int $evaluationId, User $by): int
    {
        $grades = Grade::where('course_id', $course->id)
            ->where('evaluation_id', $evaluationId)
            ->where('status', GradeStatus::Validated)
            ->with('user', 'evaluation')
            ->get();

        foreach ($grades as $grade) {
            $grade->update(['status' => GradeStatus::Published, 'published_at' => now()]);
            $this->notify($course, $grade);

            if ($evaluationId !== null) {
                ($this->refreshFinal)($course, $grade->user);
            } elseif ($grade->value >= (float) $course->pass_mark) {
                ($this->issueCertificate)($course, $grade->user);
            }
        }

        if ($grades->isNotEmpty()) {
            ActivityLog::record('grades.published', $course, [
                'evaluation_id' => $evaluationId,
                'count' => $grades->count(),
            ], $by);
        }

        return $grades->count();
    }

    private function notify(Course $course, Grade $grade): void
    {
        $grade->user->notify(new AppNotice(
            title: 'Une note vient d\'être publiée',
            body: $grade->evaluation === null ? 'Note finale de « :course ».' : ':exam, dans « :course ».',
            url: route('learn.grades'),
            icon: 'grade',
            params: ['exam' => $grade->evaluation?->title ?? '', 'course' => $course->title],
        ));
    }
}
