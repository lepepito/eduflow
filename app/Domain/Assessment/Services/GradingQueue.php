<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\AttemptQuestion;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Actions\SubmitCorrection;
use App\Domain\Grades\Enums\CorrectionRound;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Ce qu'il reste à corriger à un formateur (C7). */
final class GradingQueue
{
    public function __construct(private readonly SubmitCorrection $corrections) {}

    /**
     * Une ligne par évaluation où ce correcteur a du travail.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function for(User $grader): Collection
    {
        return Evaluation::whereIn('course_id', Course::taughtBy($grader)->select('id'))
            ->whereHas('attempts', fn ($q) => $q->where('status', AttemptStatus::Submitted))
            ->with('course:id,title,cover')
            ->get()
            ->map(function (Evaluation $evaluation) use ($grader): array {
                $copies = $this->copies($evaluation, $grader);

                return [
                    ...$evaluation->only('id', 'title', 'double_marking', 'closes_at'),
                    'course' => $evaluation->course->only('title', 'cover'),
                    'first' => $copies->where('round', CorrectionRound::First)->count(),
                    'second' => $copies->where('round', CorrectionRound::Second)->count(),
                    'arbitration' => $copies->where('round', CorrectionRound::Arbitration)->count(),
                    'total' => $copies->count(),
                ];
            })
            ->where('total', '>', 0)
            ->values();
    }

    /**
     * Copies que ce correcteur peut encore noter, les arbitrages d'abord.
     *
     * @return Collection<int, array{attempt: Attempt, round: CorrectionRound}>
     */
    public function copies(Evaluation $evaluation, User $grader): Collection
    {
        return $evaluation->attempts()
            ->where('status', AttemptStatus::Submitted)
            ->with(['questions' => fn ($q) => $q->whereNull('score'), 'questions.corrections', 'questions.question:id,type'])
            ->orderBy('anonymous_code')
            ->get()
            ->map(function (Attempt $attempt) use ($evaluation, $grader): ?array {
                $attempt->setRelation('evaluation', $evaluation);
                $rounds = $attempt->questions
                    ->reject(fn (AttemptQuestion $item) => $item->question->type->isAutoGraded())
                    ->map(fn (AttemptQuestion $item) => $this->todo($item->setRelation('attempt', $attempt), $grader))
                    ->filter();

                return $rounds->isEmpty() ? null : [
                    'attempt' => $attempt,
                    'round' => $rounds->contains(CorrectionRound::Arbitration) ? CorrectionRound::Arbitration : $rounds->first(),
                ];
            })
            ->filter()
            ->sortByDesc(fn (array $copy) => $copy['round'] === CorrectionRound::Arbitration)
            ->values();
    }

    /** Nombre de copies à corriger, pour la pastille du menu : une seule requête, sans charger les copies. */
    public function pendingCount(User $grader): int
    {
        $corrections = fn () => DB::table('corrections')->whereColumn('corrections.attempt_question_id', 'attempt_questions.id');

        return DB::table('attempt_questions')
            ->join('attempts', 'attempts.id', '=', 'attempt_questions.attempt_id')
            ->join('evaluations', 'evaluations.id', '=', 'attempts.evaluation_id')
            ->join('questions', 'questions.id', '=', 'attempt_questions.question_id')
            ->whereIn('evaluations.course_id', Course::taughtBy($grader)->select('courses.id'))
            ->where('attempts.status', AttemptStatus::Submitted)
            ->whereNull('attempt_questions.score')
            ->whereIn('questions.type', [QuestionType::Open, QuestionType::Code, QuestionType::File])
            ->whereNotExists($corrections()->where('corrections.grader_id', $grader->id))
            ->where(fn ($q) => $q
                ->where('attempt_questions.needs_arbitration', true)
                ->orWhereRaw('(select count(*) from corrections where corrections.attempt_question_id = attempt_questions.id) < evaluations.double_marking + 1'))
            ->distinct()
            ->count('attempts.id');
    }

    /** Passage à faire sur cette réponse, ou null si ce correcteur l'a déjà notée. */
    private function todo(AttemptQuestion $item, User $grader): ?CorrectionRound
    {
        $round = $this->corrections->availableRound($item, $grader);

        return $round !== null && $item->corrections->doesntContain('grader_id', $grader->id) ? $round : null;
    }
}
