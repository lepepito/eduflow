<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Assessment\Actions\CloseExpiredAttempts;
use App\Domain\Assessment\Actions\ReportIncident;
use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\StartAttempt;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Services\CopyPresenter;
use App\Http\Controllers\Learner\EvaluationController;
use App\Http\Presenters\AttemptPresenter;
use App\Http\Requests\SaveAnswersRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Passage d'une évaluation : mêmes règles que sur le site, le serveur reste seul maître du temps (C3, C4). */
class AttemptController extends ApiController
{
    public function __construct(private readonly CopyPresenter $copy) {}

    public function evaluations(Request $request, EvaluationController $evaluations): JsonResponse
    {
        $filters = $request->validate([
            'filter.state' => ['nullable', 'in:open,upcoming,in_progress,locked,awaiting,graded,missed'],
            'filter.course' => ['nullable', 'string'],
        ])['filter'] ?? [];

        return response()->json(['data' => $evaluations->list($request->user())
            ->when($filters['state'] ?? null, fn ($list, $state) => $list->where('state', $state))
            ->when($filters['course'] ?? null, fn ($list, $slug) => $list->where('course.slug', $slug))
            ->values()]);
    }

    public function start(Request $request, Evaluation $evaluation, StartAttempt $start): JsonResponse
    {
        $attempt = $start($evaluation, $request->user());

        // Une copie déjà commencée est rendue telle quelle : 200, et pas 201.
        return response()->json(['data' => $this->present($attempt)], $attempt->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, Attempt $attempt, CloseExpiredAttempts $closeExpired): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);
        $closeExpired(fn ($query) => $query->whereKey($attempt->id));

        return response()->json(['data' => $this->present($attempt->refresh())]);
    }

    public function save(SaveAnswersRequest $request, Attempt $attempt, SaveAnswers $save): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);
        $saved = $save($attempt, $request->answers(), $request->boolean('offline'));

        return response()->json(['data' => [
            'saved' => $saved,
            ...AttemptPresenter::clock($attempt->refresh()),
            'messages' => AttemptPresenter::messagesAfter($attempt, $request->integer('last_message_id')),
        ]]);
    }

    public function incident(Request $request, Attempt $attempt, ReportIncident $report): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);
        $data = $request->validate([
            'type' => ['required', Rule::enum(IncidentType::class)->except(IncidentType::LateSync)],
            'client_at' => ['nullable', 'date'],
        ]);

        if ($attempt->isOpen()) {
            $report($attempt, IncidentType::from($data['type']), [], isset($data['client_at']) ? CarbonImmutable::parse($data['client_at']) : null);
        }

        return response()->json(['data' => AttemptPresenter::clock($attempt)], 201);
    }

    public function submit(Request $request, Attempt $attempt, SubmitAttempt $submit): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);
        $submit($attempt);

        return response()->json(['data' => AttemptPresenter::clock($attempt->refresh())]);
    }

    /** @return array<string, mixed> */
    private function present(Attempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'evaluation' => $attempt->evaluation->only('id', 'title', 'kind', 'instructions'),
            ...$attempt->only('seat', 'started_at', 'submitted_at'),
            'room' => $attempt->room?->name,
            ...AttemptPresenter::snapshot($attempt),
            // Une copie remise se relit sur le site, une fois corrigée.
            'questions' => $attempt->isOpen() ? $this->copy->forCandidate($attempt) : [],
        ];
    }

    private function authorizeCandidate(Request $request, Attempt $attempt): void
    {
        abort_unless($attempt->user_id === $request->user()->id, 404);
    }
}
