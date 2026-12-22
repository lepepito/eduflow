<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\AttemptQuestion;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Services\CopyPresenter;
use App\Domain\Assessment\Services\GradingQueue;
use App\Domain\Content\Models\Media;
use App\Domain\Grades\Actions\SubmitCorrection;
use App\Domain\Grades\Enums\CorrectionRound;
use App\Domain\Grades\Models\Correction;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Correction manuelle des copies, sans jamais montrer le nom du candidat (C7). */
class GradingController extends Controller
{
    public function __construct(private readonly GradingQueue $queue) {}

    public function index(Request $request): Response
    {
        return Inertia::render('teach/Grading', ['queue' => $this->queue->for($request->user())]);
    }

    /** Ouvre la prochaine copie à corriger de cette évaluation. */
    public function next(Request $request, Evaluation $evaluation): RedirectResponse
    {
        $copy = $this->queue->copies($evaluation, $request->user())->first();

        if ($copy === null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Toutes les copies de « :title » sont corrigées.', ['title' => $evaluation->title])]);

            return redirect()->route('teach.grading.index');
        }

        return redirect()->route('teach.grading.copy', [$evaluation, $copy['attempt']->anonymous_code]);
    }

    public function copy(Request $request, Evaluation $evaluation, string $code, CopyPresenter $presenter, SubmitCorrection $corrections): Response
    {
        $attempt = $this->find($evaluation, $code);
        $user = $request->user();
        $copies = $this->queue->copies($evaluation, $user);
        $answers = $attempt->answers()->get()->keyBy('question_id');

        $items = $attempt->questions()->with('question', 'corrections.grader:id,name')->get()
            ->reject(fn (AttemptQuestion $item) => $item->question->type->isAutoGraded())
            ->map(function (AttemptQuestion $item) use ($presenter, $corrections, $user, $answers, $attempt): array {
                $round = $corrections->availableRound($item->setRelation('attempt', $attempt), $user);
                $own = $item->corrections->firstWhere('grader_id', $user->id);
                $answer = $answers->get($item->question_id)?->value;

                return [
                    ...$presenter->question($item),
                    'item_id' => $item->id,
                    'answer' => $answer,
                    // Seulement un fichier déposé par ce candidat : le numéro envoyé par son navigateur est falsifiable.
                    'file_url' => isset($answer['media_id'])
                        ? Media::where('owner_id', $attempt->user_id)->where('kind', 'submission')->find($answer['media_id'])?->signedUrl($user)
                        : null,
                    'rubric' => $item->question->rubric,
                    'explanation' => $item->question->explanation,
                    'round' => $round,
                    'own' => $own?->only('score', 'rubric_scores', 'comment'),
                    // Le second correcteur ne voit pas la première note. Seul l'arbitre voit les deux.
                    'others' => $round === CorrectionRound::Arbitration
                        ? $item->corrections->map(fn (Correction $c) => $c->only('score', 'rubric_scores', 'comment'))->values()
                        : [],
                ];
            })->values();

        return Inertia::render('teach/Copy', [
            'evaluation' => [...$evaluation->only('id', 'title', 'double_marking'), 'marking_gap' => (float) $evaluation->marking_gap],
            'code' => $attempt->anonymous_code,
            'items' => $items,
            'remaining' => $copies->count(),
            'is_done' => $copies->doesntContain(fn (array $copy) => $copy['attempt']->id === $attempt->id),
        ]);
    }

    public function store(Request $request, Evaluation $evaluation, string $code, SubmitCorrection $submit): RedirectResponse
    {
        $attempt = $this->find($evaluation, $code);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer'],
            'items.*.rubric_scores' => ['required', 'array'],
            'items.*.rubric_scores.*' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.comment' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($data, $attempt, $submit, $request): void {
            foreach ($data['items'] as $row) {
                $item = $attempt->questions()->with('question')->findOrFail($row['item_id']);
                $limits = array_column($item->question->rubric ?? [], 'points');
                // Chaque critère est borné par son barème, quoi qu'envoie le navigateur.
                $scores = array_map(fn (float $max, int $i) => min($max, (float) ($row['rubric_scores'][$i] ?? 0)), $limits, array_keys($limits));

                $submit($item, $request->user(), array_sum($scores), $scores, $row['comment'] ?? null);
            }
        });

        return redirect()->route('teach.grading.next', $evaluation);
    }

    private function find(Evaluation $evaluation, string $code): Attempt
    {
        return $evaluation->attempts()->where('anonymous_code', $code)->firstOrFail();
    }
}
