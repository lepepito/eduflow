<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Exceptions\NotEnoughQuestions;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\Question;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Tire les questions d'un candidat (C2).
 *
 * Le hasard vient d'un générateur initialisé par la graine de la tentative : avec la même
 * graine, le jury rejoue exactement le même tirage.
 */
final class QuestionDrawer
{
    /**
     * @return list<array{question: Question, option_order: array<string, list<string>>|null}>
     */
    public function draw(Evaluation $evaluation, int $seed): array
    {
        $random = new Randomizer(new Xoshiro256StarStar($seed));
        $picked = [];

        foreach ($evaluation->draw_rules as $rule) {
            // Tri par id : l'ordre du vivier ne dépend pas de la base de données.
            $pool = Question::where('bank_id', $rule['bank_id'])
                ->where('is_active', true)
                ->when($rule['theme'] ?? null, fn ($q, $theme) => $q->where('theme', $theme))
                ->when($rule['difficulty'] ?? null, fn ($q, $difficulty) => $q->where('difficulty', $difficulty))
                ->whereNotIn('id', array_keys($picked))
                ->orderBy('id')
                ->pluck('weight', 'id')
                ->all();

            if (count($pool) < $rule['count']) {
                throw new NotEnoughQuestions($evaluation, $rule, count($pool));
            }

            foreach ($this->weightedSample($pool, (int) $rule['count'], $random) as $id) {
                $picked[$id] = $id;
            }
        }

        $ids = array_values($picked);

        if ($evaluation->shuffle_questions) {
            $ids = $random->shuffleArray($ids);
        }

        $questions = Question::findMany($ids)->keyBy('id');

        return array_map(fn (int $id) => [
            'question' => $questions[$id],
            'option_order' => $evaluation->shuffle_options ? $this->shuffleOptions($questions[$id], $random) : null,
        ], $ids);
    }

    /**
     * Tirage pondéré sans remise (Efraimidis et Spirakis) : chaque question reçoit la clé
     * u^(1/poids), avec u uniforme sur ]0,1[, et on garde les plus grandes.
     *
     * @param  array<int, int>  $pool  id => poids
     * @return list<int>
     */
    public function weightedSample(array $pool, int $count, Randomizer $random): array
    {
        $keys = [];

        foreach ($pool as $id => $weight) {
            $keys[$id] = max($random->nextFloat(), PHP_FLOAT_MIN) ** (1 / max(1, $weight));
        }

        arsort($keys);

        return array_slice(array_keys($keys), 0, $count);
    }

    /** @return array<string, list<string>>|null */
    private function shuffleOptions(Question $question, Randomizer $random): ?array
    {
        $ids = fn (string $group) => array_column($question->options[$group] ?? [], 'id');

        return match ($question->type) {
            QuestionType::Single, QuestionType::Multiple => ['choices' => $random->shuffleArray($ids('choices'))],
            QuestionType::Matching => ['right' => $random->shuffleArray($ids('right'))],
            default => null,
        };
    }
}
