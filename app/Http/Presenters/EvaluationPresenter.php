<?php

namespace App\Http\Presenters;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Learning\Rules\LearnerFacts;
use App\Domain\Learning\Rules\RuleParser;
use Illuminate\Support\Collection;

final class EvaluationPresenter
{
    /** @return array<string, mixed> */
    public static function summary(Evaluation $evaluation): array
    {
        return [
            'id' => $evaluation->id,
            'title' => $evaluation->title,
            'kind' => $evaluation->kind,
            'kind_label' => $evaluation->kind->label(),
            'course' => ['title' => $evaluation->course->title, 'slug' => $evaluation->course->slug, 'cover' => $evaluation->course->cover],
            'opens_at' => $evaluation->opens_at,
            'closes_at' => $evaluation->closes_at,
            'duration_min' => $evaluation->duration_min,
            'questions' => $evaluation->questionCount(),
            'secure_mode' => $evaluation->secure_mode,
        ];
    }

    /**
     * Où en est l'apprenant : in_progress, locked, upcoming, open, awaiting, graded ou missed.
     *
     * @param  Collection<int, Attempt>  $attempts  ses tentatives, de la plus récente à la plus ancienne
     * @return array<string, mixed>
     */
    public static function forLearner(Evaluation $evaluation, Collection $attempts, LearnerFacts $facts, bool $gradeIsPublished): array
    {
        $last = $attempts->first();
        $isQuiz = $evaluation->kind === EvaluationKind::Quiz;
        $max = $evaluation->isExam() ? 1 : $evaluation->max_attempts;
        $canRetry = $max === null || $attempts->count() < $max;

        $state = match (true) {
            $last?->isOpen() === true => 'in_progress',
            $last !== null && ! $canRetry && ! $isQuiz => $gradeIsPublished ? 'graded' : 'awaiting',
            $last !== null && ! $canRetry => 'graded',
            $evaluation->window() === 'upcoming' => 'upcoming',
            $evaluation->window() === 'closed' => $last === null ? 'missed' : 'graded',
            ! RuleParser::parse($evaluation->access_rule)->isSatisfiedBy($facts) => 'locked',
            default => 'open',
        };

        return [
            ...self::summary($evaluation),
            'state' => $state,
            'attempts' => $attempts->count(),
            'max_attempts' => $max,
            'last_attempt_id' => $last?->id,
            // La note d'un examen reste cachée jusqu'à sa publication par le jury (C9).
            'score' => $isQuiz ? $attempts->max('score') : ($gradeIsPublished ? $last?->score : null),
        ];
    }
}
