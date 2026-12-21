<?php

namespace Database\Seeders\Demo;

use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\Answer;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Question;
use Illuminate\Support\Collection;

/**
 * Répond à la place d'un candidat. Chacun a un niveau : plus il est élevé et plus la question
 * est facile, plus il a de chances de bien répondre. Les statistiques obtenues sont donc crédibles.
 */
final class AnswerSimulator
{
    private const ESSAYS = [
        'Une table en 2FN n\'a pas de dépendance partielle, mais elle peut garder une dépendance transitive. Exemple : Commande(id, client, code_postal, ville). La ville dépend du code postal, donc elle est répétée à chaque commande.',
        'Sans clé étrangère, rien n\'empêche d\'insérer une commande pour un client qui n\'existe pas. Le gain à l\'écriture est faible, alors que réparer des données orphelines coûte cher.',
        'La 2FN enlève les redondances liées à une partie de la clé. Il en reste si un attribut dépend d\'un autre attribut.',
        'Le tri par insertion est en O(n²) mais il devient linéaire quand la liste est presque triée. Je le choisirais pour ajouter quelques éléments à une liste déjà triée.',
    ];

    private const CODE = "SELECT m.titre, e.nom, i.note\nFROM   inscription i\nJOIN   etudiant e ON e.id = i.etudiant_id\nJOIN   module   m ON m.id = i.module_id\nWHERE  i.note = (SELECT MAX(j.note) FROM inscription j WHERE j.module_id = i.module_id);";

    /** Niveau entre 0 et 1, stable pour un même apprenant. */
    public function ability(int $userId): float
    {
        return 0.25 + (crc32("niveau-{$userId}") % 700) / 1000;
    }

    /** @param float $share part de la copie remplie */
    public function answer(Attempt $attempt, ?float $ability = null, float $share = 1.0): void
    {
        $ability ??= $this->ability($attempt->user_id);
        $items = $attempt->questions()->with('question')->get();

        app(SaveAnswers::class)($attempt, $items->take((int) ceil($items->count() * $share))->map(fn ($item) => [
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
        $questions = Question::findMany($shared)->filter(fn (Question $q) => $q->type->isAutoGraded())->take(5);

        foreach ($questions as $question) {
            Answer::whereIn('attempt_id', [$a, $b])
                ->where('question_id', $question->id)
                ->update(['value' => json_encode($this->wrong($question))]);
        }
    }

    /** @return array<string, mixed>|null */
    private function value(Question $question, float $ability): ?array
    {
        if ($question->type === QuestionType::Open) {
            return ['text' => self::ESSAYS[array_rand(self::ESSAYS)]];
        }
        if ($question->type === QuestionType::Code) {
            return ['code' => self::CODE];
        }
        if ($question->type === QuestionType::File) {
            return null;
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
