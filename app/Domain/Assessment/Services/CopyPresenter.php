<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\AttemptQuestion;
use App\Domain\Assessment\Models\Question;

/** Met en forme une copie. Le candidat ne reçoit jamais le corrigé pendant l'épreuve. */
final class CopyPresenter
{
    /** @return list<array<string, mixed>> */
    public function forCandidate(Attempt $attempt): array
    {
        return $attempt->questions()->with('question')->get()
            ->map(fn (AttemptQuestion $item) => $this->question($item))
            ->all();
    }

    /**
     * Copie corrigée : réponse donnée, corrigé, note et commentaires.
     *
     * @return list<array<string, mixed>>
     */
    public function withCorrection(Attempt $attempt): array
    {
        $answers = $attempt->answers()->get()->keyBy('question_id');

        return $attempt->questions()->with('question', 'corrections.grader:id,name')->get()
            ->map(fn (AttemptQuestion $item) => [
                ...$this->question($item),
                'answer' => $answers->get($item->question_id)?->value,
                'solution' => $item->question->solution,
                'explanation' => $item->question->explanation,
                'rubric' => $item->question->rubric,
                'score' => $item->score,
                'comments' => $item->corrections->pluck('comment')->filter()->values()->all(),
            ])->all();
    }

    /** @return array<string, mixed> */
    public function question(AttemptQuestion $item): array
    {
        $question = $item->question;

        return [
            'id' => $question->id,
            'position' => $item->position,
            'type' => $question->type,
            'type_label' => $question->type->label(),
            'points' => $item->points,
            'statement' => $question->statement,
            'options' => $this->options($question, $item->option_order ?? []),
        ];
    }

    /**
     * Options dans l'ordre figé pour ce candidat.
     *
     * @param  array<string, list<string>>  $order
     * @return array<string, mixed>|null
     */
    private function options(Question $question, array $order): ?array
    {
        $options = $question->options;

        foreach ($order as $group => $ids) {
            $byId = array_column($options[$group] ?? [], null, 'id');
            $options[$group] = array_values(array_filter(array_map(fn (string $id) => $byId[$id] ?? null, $ids)));
        }

        if ($question->type === QuestionType::Cloze) {
            preg_match_all('/\[\[(\w+)\]\]/', $question->statement, $matches);
            $options['blanks'] = $matches[1];
        }

        return $options;
    }
}
