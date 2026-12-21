<?php

namespace App\Domain\Grades\Actions;

use App\Domain\Certification\Actions\IssueCertificate;
use App\Domain\Certification\Actions\RevokeCertificate;
use App\Domain\Certification\Enums\CertificateStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Grades\Models\GradeRectification;
use App\Domain\Grades\Services\FinalGradeCalculator;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Seule façon de changer une note publiée : la nouvelle valeur et sa trace (ancienne valeur,
 * nouvelle valeur, motif, auteur) sont écrites dans la même transaction (§6, recette n°5).
 */
final class RectifyGrade
{
    public function __construct(
        private readonly FinalGradeCalculator $calculator,
        private readonly RefreshFinalGrade $refreshFinal,
        private readonly IssueCertificate $issueCertificate,
        private readonly RevokeCertificate $revokeCertificate,
    ) {}

    public function __invoke(Grade $grade, float $newValue, string $reason, User $author): GradeRectification
    {
        if (! $grade->isPublished()) {
            throw new LogicException('Seule une note publiée se rectifie.');
        }

        $trace = DB::transaction(function () use ($grade, $newValue, $reason, $author): GradeRectification {
            $trace = $this->write($grade, $newValue, $reason, $author);
            $this->propagate($grade, $author);

            return $trace;
        });

        $grade->user->notify(new AppNotice(
            title: 'Une de vos notes a été rectifiée',
            body: ':old/20 devient :new/20. Motif : :reason',
            url: route('learn.grades'),
            icon: 'grade',
            params: ['old' => (float) $trace->old_value, 'new' => (float) $trace->new_value, 'reason' => $reason],
        ));

        return $trace;
    }

    private function write(Grade $grade, float $newValue, string $reason, User $author): GradeRectification
    {
        $trace = $grade->rectifications()->create([
            'old_value' => $grade->value,
            'new_value' => $newValue,
            'reason' => $reason,
            'author_id' => $author->id,
        ]);

        Grade::whileRectifying(fn () => $grade->update(['value' => $newValue]));

        ActivityLog::record('grade.rectified', $grade, [
            'learner' => $grade->user->name,
            'old' => $trace->old_value,
            'new' => $trace->new_value,
            'reason' => $reason,
        ], $author);

        return $trace;
    }

    /** Une note d'épreuve rectifiée change la note finale, qui garde elle aussi sa trace si elle était publiée. */
    private function propagate(Grade $grade, User $author): void
    {
        $course = $grade->course;

        if ($grade->evaluation_id !== null) {
            $final = Grade::finals()->where('course_id', $course->id)->where('user_id', $grade->user_id)->first();
            $value = $this->calculator->compute($course, $grade->user);

            if ($final === null || ! $final->isPublished()) {
                ($this->refreshFinal)($course, $grade->user);

                return;
            }

            if ($value === null || $value === $final->value) {
                return;
            }

            $this->write($final, $value, "Suite à la rectification de « {$grade->evaluation->title} »", $author);
            $grade = $final;
        }

        if ($grade->value >= (float) $course->pass_mark) {
            ($this->issueCertificate)($course, $grade->user);

            return;
        }

        // La note finale ne suffit plus : le certificat déjà délivré est révoqué.
        $grade->user->certificates()
            ->where('course_id', $course->id)
            ->where('status', CertificateStatus::Valid)
            ->get()
            ->each(fn ($certificate) => ($this->revokeCertificate)(
                $certificate,
                "Note finale rectifiée à {$grade->value}/20, sous le seuil de réussite.",
                $author,
            ));
    }
}
