<?php

namespace Database\Seeders\Demo;

use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\Answer;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Question;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Répond à la place d'un candidat. Chacun a un niveau : plus il est élevé et plus la question
 * est facile, plus il a de chances de bien répondre. Les statistiques obtenues sont donc crédibles.
 */
final class AnswerSimulator
{
    /** @var array<string, list<array{0: string, 1: string}>> */
    private readonly array $essays;

    public function __construct()
    {
        $this->essays = require __DIR__.'/essays.php';
    }

    /** Niveau entre 0 et 1, stable pour un même apprenant d'une remise à zéro à l'autre. */
    public function ability(User $user): float
    {
        return 0.25 + (crc32("niveau-{$user->email}") % 700) / 1000;
    }

    /** @param float $share part de la copie remplie */
    public function answer(Attempt $attempt, ?float $ability = null, float $share = 1.0): void
    {
        $ability ??= $this->ability($attempt->user);
        $items = $attempt->questions()->with('question')->get();

        app(SaveAnswers::class)($attempt->id, $items->take((int) ceil($items->count() * $share))->map(fn ($item) => [
            'question_id' => $item->question_id,
            'value' => $this->value($item->question, $ability),
            'seq' => 1,
        ])->all());
    }

    /**
     * Donne les mêmes mauvaises réponses à deux candidats qui ont tiré beaucoup de questions
     * communes, pour montrer la détection de similarité.
     *
     * @param  Collection<int, Attempt>  $attempts
     */
    public function plantSimilarCopies(Collection $attempts): void
    {
        $drawn = $attempts->mapWithKeys(fn (Attempt $a) => [$a->id => $a->questions()->pluck('question_id')->all()]);
        $best = [null, null, []];

        foreach ($drawn as $a => $first) {
            foreach ($drawn as $b => $second) {
                $shared = array_values(array_intersect($first, $second));

                if ($a < $b && count($shared) > count($best[2])) {
                    $best = [$a, $b, $shared];
                }
            }
        }

        [$a, $b, $shared] = $best;
        [$written, $closed] = Question::findMany($shared)->partition(fn (Question $q) => ! $q->type->isAutoGraded());
        $questions = $closed->take(5);

        // Un long texte recopié, avec deux mots changés.
        foreach ([$a => ['par exemple', 'recopiée'], $b => ['typiquement', 'répétée']] as $attemptId => [$for, $copied]) {
            Answer::where('attempt_id', $attemptId)->whereIn('question_id', $written->pluck('id'))->update(['value' => json_encode(['text' => "Une table en deuxième forme normale ne dépend jamais d'une partie de sa clé, mais on y trouve encore des redondances quand un attribut dépend d'un autre attribut qui n'est pas la clé. On peut prendre {$for} une table Livre avec un identifiant, un titre, le nom de l'éditeur et l'adresse de l'éditeur. L'adresse dépend de l'éditeur et pas du livre, donc elle est {$copied} pour chaque livre du même éditeur, et si l'éditeur déménage il faut corriger toutes les lignes sans en oublier une seule."])]);
        }

        foreach ($questions as $question) {
            Answer::whereIn('attempt_id', [$a, $b])
                ->where('question_id', $question->id)
                ->update(['value' => json_encode($this->wrong($question))]);
        }
    }

    /**
     * Réponse rédigée d'un candidat de ce niveau, et commentaire du correcteur.
     *
     * @return array{0: string, 1: string}|null
     */
    public function essay(Question $question, float $ability): ?array
    {
        foreach ($this->essays as $extract => $levels) {
            if (str_contains($question->statement, $extract)) {
                return $levels[$ability < 0.45 ? 0 : ($ability < 0.72 ? 1 : 2)];
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function value(Question $question, float $ability): ?array
    {
        if (! $question->type->isAutoGraded()) {
            $text = $this->essay($question, $ability)[0] ?? null;

            return $text === null ? null : [$question->type === QuestionType::Code ? 'code' : 'text' => $text];
        }

        // Modèle logistique : à niveau égal à la difficulté, une chance sur deux.
        $difficulty = [1 => 0.25, 2 => 0.5, 3 => 0.75][$question->difficulty] ?? 0.5;
        $succeeds = mt_rand() / mt_getrandmax() < 1 / (1 + exp(-7 * ($ability - $difficulty)));

        return $succeeds ? $this->right($question) : $this->wrong($question);
    }

    /** @return array<string, mixed> */
    private function right(Question $question): array
    {
        return $question->type === QuestionType::Cloze
            ? ['blanks' => array_map(fn (array $accepted) => $accepted[0], $question->solution['blanks'])]
            : $question->solution;
    }

    /** @return array<string, mixed> */
    private function wrong(Question $question): array
    {
        $solution = $question->solution;
        $pick = fn (array $items) => $items[array_rand($items)];

        return match ($question->type) {
            QuestionType::Single => ['choice' => $pick(array_values(array_diff(array_column($question->options['choices'], 'id'), [$solution['choice']])))],
            QuestionType::Multiple => ['choices' => [$solution['choices'][0], $pick(array_values(array_diff(array_column($question->options['choices'], 'id'), $solution['choices'])))]],
            QuestionType::TrueFalse => ['value' => ! $solution['value']],
            QuestionType::Matching => ['pairs' => array_combine(array_keys($solution['pairs']), [...array_slice(array_values($solution['pairs']), 1), array_values($solution['pairs'])[0]])],
            default => ['blanks' => array_map(fn () => 'je ne sais plus', $solution['blanks'])],
        };
    }
}
