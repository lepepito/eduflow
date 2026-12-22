<?php

namespace App\Domain\Assessment\Jobs;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Models\SimilarityFlag;
use App\Domain\Assessment\Services\ItemAnalysis;
use App\Domain\Assessment\Services\SimilarityDetector;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

/** Calcule les statistiques d'une épreuve et cherche les copies suspectes, une fois les copies remises. */
class AnalyzeEvaluation implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Evaluation $evaluation) {}

    public function handle(ItemAnalysis $analysis, SimilarityDetector $detector): void
    {
        $attempts = $this->evaluation->attempts()
            ->where('status', '!=', AttemptStatus::InProgress)
            ->with('questions.question:id,type', 'answers')
            ->get();

        $ratios = $attempts->mapWithKeys(fn (Attempt $a) => [$a->id => $a->questions
            ->whereNotNull('score')
            ->mapWithKeys(fn ($q) => [$q->question_id => $q->points > 0 ? $q->score / $q->points : 0.0])
            ->all()]);

        $items = $analysis->items($ratios);

        $this->evaluation->update(['stats' => [
            ...$analysis->summary($attempts->whereNotNull('score')->pluck('score')),
            'submitted' => $attempts->count(),
            'items' => $items,
            'analyzed_at' => now()->toIso8601String(),
        ]]);

        foreach ($items as $item) {
            Question::whereKey($item['question_id'])->update(['stats' => json_encode([
                'count' => $item['count'],
                'difficulty' => $item['difficulty'],
                'discrimination' => $item['discrimination'],
            ])]);
        }

        $this->flagSimilarCopies($attempts, $detector);
    }

    /** @param Collection<int, Attempt> $attempts */
    private function flagSimilarCopies(Collection $attempts, SimilarityDetector $detector): void
    {
        $copies = $attempts->map(function (Attempt $attempt): array {
            $answers = $attempt->answers->keyBy('question_id');
            $errors = $texts = [];

            foreach ($attempt->questions as $item) {
                $value = $answers->get($item->question_id)?->value;

                if ($value === null) {
                    continue;
                }

                if (! $item->question->type->isAutoGraded()) {
                    $texts[] = (string) ($value['text'] ?? $value['code'] ?? '');
                } elseif ($item->score < $item->points) {
                    $errors[$item->question_id] = $this->fingerprint($value);
                }
            }

            return ['id' => $attempt->id, 'errors' => $errors, 'text' => implode("\n", $texts)];
        })->values()->all();

        SimilarityFlag::where('evaluation_id', $this->evaluation->id)->where('status', 'open')->delete();
        $known = SimilarityFlag::where('evaluation_id', $this->evaluation->id)->get()
            ->mapWithKeys(fn (SimilarityFlag $f) => ["{$f->attempt_a_id}-{$f->attempt_b_id}-{$f->method}" => true]);

        for ($i = 0; $i < count($copies); $i++) {
            for ($j = $i + 1; $j < count($copies); $j++) {
                [$a, $b] = [$copies[$i], $copies[$j]];

                if (($errors = $detector->sharedErrors($a['errors'], $b['errors'])) !== null) {
                    $this->flag($known, $a['id'], $b['id'], 'shared_errors', $errors['score'], ['shared' => $errors['shared']]);
                }

                if (($similarity = $detector->textSimilarity($a['text'], $b['text'])) >= 60) {
                    $this->flag($known, $a['id'], $b['id'], 'text', $similarity, []);
                }
            }
        }
    }

    /**
     * @param  Collection<string, bool>  $known  signalements déjà traités par le jury
     * @param  array<string, mixed>  $details
     */
    private function flag(Collection $known, int $a, int $b, string $method, float $score, array $details): void
    {
        if (! $known->has("{$a}-{$b}-{$method}")) {
            SimilarityFlag::create([
                'evaluation_id' => $this->evaluation->id,
                'attempt_a_id' => $a,
                'attempt_b_id' => $b,
                'method' => $method,
                'score' => $score,
                'details' => $details,
            ]);
        }
    }

    /**
     * L'ordre des cases cochées ne compte pas.
     *
     * @param  array<string, mixed>  $value
     */
    private function fingerprint(array $value): string
    {
        array_walk($value, function (&$part): void {
            if (is_array($part)) {
                array_is_list($part) ? sort($part) : ksort($part);
            }
        });

        return (string) json_encode($value);
    }
}
