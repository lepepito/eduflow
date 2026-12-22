<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Services\CopyPresenter;
use App\Domain\Assessment\Services\ExamGate;
use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Models\Grade;
use App\Domain\Learning\Rules\RuleLabels;
use App\Domain\Learning\Rules\RuleParser;
use App\Domain\Learning\Services\CourseOutline;
use App\Domain\Learning\Services\DatabaseLearnerFacts;
use App\Domain\Learning\Services\Remediation;
use App\Http\Controllers\Controller;
use App\Http\Presenters\EvaluationPresenter;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class EvaluationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('learn/Evaluations', ['evaluations' => $this->list($request->user())]);
    }

    /** Page d'accueil d'une épreuve : consignes, durée et conditions, avant de commencer. */
    public function show(Request $request, Evaluation $evaluation, ExamGate $gate): Response
    {
        $user = $request->user();
        abort_unless($evaluation->status === EvaluationStatus::Ready && $user->isEnrolledIn($evaluation->course), 404);

        $summary = $this->present($evaluation, $user);
        $extra = $user->extraTimePercent();

        return Inertia::render('learn/Evaluation', [
            'evaluation' => [
                ...$summary,
                'instructions' => $evaluation->instructions,
                'pass_score' => (float) $evaluation->pass_score,
                'extra_minutes' => (int) round($evaluation->duration_min * $extra / 100),
            ],
            'refusal' => in_array($summary['state'], ['in_progress', 'open'], true)
                ? null
                : $gate->refusal($evaluation, $user)?->getMessage(),
            'lock' => $summary['state'] !== 'locked' ? null : RuleParser::parse($evaluation->access_rule)->explain(
                new DatabaseLearnerFacts($user),
                $evaluation->course->currentVersion
                    ? CourseOutline::labelsFor($evaluation->course, $evaluation->course->currentVersion)
                    : new RuleLabels,
            ),
            'server_now' => now(),
        ]);
    }

    /** Copie corrigée. Un quiz s'ouvre aussitôt ; un examen, seulement une fois la note publiée (C9). */
    public function result(Request $request, Attempt $attempt, CopyPresenter $copy, Remediation $remediation): Response
    {
        abort_unless($attempt->user_id === $request->user()->id && ! $attempt->isOpen(), 404);

        $evaluation = $attempt->evaluation;
        $grade = Grade::published()->where('attempt_id', $attempt->id)->first();
        $isVisible = $attempt->status === AttemptStatus::Graded
            && ($evaluation->kind === EvaluationKind::Quiz || $grade !== null);

        return Inertia::render('learn/Result', [
            'evaluation' => [...EvaluationPresenter::summary($evaluation), 'pass_score' => (float) $evaluation->pass_score],
            'attempt' => [
                ...$attempt->only('id', 'number', 'started_at', 'submitted_at', 'submitted_by'),
                // La note publiée fait foi : elle a pu être rectifiée depuis la correction.
                'score' => $isVisible ? ($grade->value ?? $attempt->score) : null,
            ],
            'questions' => $isVisible ? $copy->withCorrection($attempt) : null,
            'advice' => $isVisible ? $remediation->after($attempt) : [],
            'lesson_key' => $evaluation->kind === EvaluationKind::Quiz
                ? $evaluation->course->currentVersion?->lessons()->where('evaluation_id', $evaluation->id)->value('lessons.key')
                : null,
            'can_retry' => $evaluation->kind === EvaluationKind::Quiz
                && ($evaluation->max_attempts === null || $evaluation->attempts()->where('user_id', $attempt->user_id)->count() < $evaluation->max_attempts),
        ]);
    }

    /**
     * Évaluations des cours suivis, avec l'état propre à l'apprenant.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function list(User $user, ?Course $course = null): Collection
    {
        $courseIds = $course !== null ? [$course->id] : $user->enrollments()->active()->pluck('course_id');

        $evaluations = Evaluation::whereIn('course_id', $courseIds)
            ->where('status', EvaluationStatus::Ready)
            ->with('course:id,title,slug,cover,institution_id')
            ->orderByRaw('closes_at is null, closes_at')
            ->get();

        $attempts = Attempt::whereIn('evaluation_id', $evaluations->pluck('id'))
            ->where('user_id', $user->id)
            ->latest('id')
            ->get()
            ->groupBy('evaluation_id');

        $published = Grade::published()->where('user_id', $user->id)->pluck('evaluation_id')->filter()->flip();
        $facts = new DatabaseLearnerFacts($user);

        return $evaluations->map(fn (Evaluation $evaluation) => EvaluationPresenter::forLearner(
            $evaluation,
            $attempts->get($evaluation->id, collect()),
            $facts,
            $published->has($evaluation->id),
        ));
    }

    /** @return array<string, mixed> */
    private function present(Evaluation $evaluation, User $user): array
    {
        return EvaluationPresenter::forLearner(
            $evaluation,
            Attempt::where('evaluation_id', $evaluation->id)->where('user_id', $user->id)->latest('id')->get(),
            new DatabaseLearnerFacts($user),
            Grade::published()->where('evaluation_id', $evaluation->id)->where('user_id', $user->id)->exists(),
        );
    }
}
