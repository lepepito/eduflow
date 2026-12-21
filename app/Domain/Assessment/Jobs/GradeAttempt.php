<?php

namespace App\Domain\Assessment\Jobs;

use App\Domain\Assessment\Actions\FinalizeAttempt;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Services\AutoGrader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Corrige les questions fermées d'une copie, puis calcule sa note si plus rien n'attend un correcteur. */
class GradeAttempt implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly Attempt $attempt) {}

    public function handle(AutoGrader $grader, FinalizeAttempt $finalize): void
    {
        $answers = $this->attempt->answers()->get()->keyBy('question_id');

        foreach ($this->attempt->questions()->with('question')->get() as $item) {
            $ratio = $grader->ratio($item->question, $answers->get($item->question_id)?->value);

            if ($ratio !== null) {
                $item->update(['score' => round($ratio * $item->points, 2)]);
            }
        }

        $finalize($this->attempt);
    }
}
