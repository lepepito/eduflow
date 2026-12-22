<?php

namespace App\Http\Controllers\Exam;

use App\Domain\Assessment\Actions\CloseExpiredAttempts;
use App\Domain\Assessment\Actions\ReportIncident;
use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\StartAttempt;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Assessment\Exceptions\AttemptRefused;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\RoomMessage;
use App\Domain\Assessment\Services\CopyPresenter;
use App\Domain\Content\Models\Media;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAnswersRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AttemptController extends Controller
{
    public function start(Request $request, Evaluation $evaluation, StartAttempt $start): RedirectResponse
    {
        return redirect()->route('exam.show', $start($evaluation, $request->user()));
    }

    public function show(Request $request, Attempt $attempt, CopyPresenter $copy, CloseExpiredAttempts $closeExpired): Response|RedirectResponse
    {
        $this->authorizeCandidate($request, $attempt);
        $closeExpired(fn ($query) => $query->whereKey($attempt->id));

        if (! $attempt->refresh()->isOpen()) {
            return redirect()->route('learn.attempts.show', $attempt);
        }

        $evaluation = $attempt->evaluation;

        return Inertia::render('exam/Player', [
            'evaluation' => [
                ...$evaluation->only('id', 'title', 'kind', 'instructions', 'secure_mode'),
                'course' => $evaluation->course->only('title', 'code', 'slug'),
            ],
            'attempt' => [
                ...$attempt->only('id', 'room_id', 'seat', 'started_at'),
                'room' => $attempt->room?->name,
                'extra_time_percent' => $request->user()->extraTimePercent(),
            ],
            'questions' => $copy->forCandidate($attempt),
            'state' => $this->snapshot($attempt),
        ]);
    }

    /** Tout ce qu'il faut pour reprendre exactement après une coupure (C4). */
    public function state(Request $request, Attempt $attempt): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);

        return response()->json($this->snapshot($attempt));
    }

    public function save(SaveAnswersRequest $request, Attempt $attempt, SaveAnswers $save): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);
        $saved = $save($attempt, $request->answers(), $request->boolean('offline'));

        return response()->json([
            'saved' => $saved,
            ...$this->clock($attempt->refresh()),
            // Annonces parues depuis le dernier appel : elles arrivent même si le WebSocket est coupé.
            'messages' => $this->messagesAfter($attempt, $request->integer('last_message_id')),
        ]);
    }

    public function incident(Request $request, Attempt $attempt, ReportIncident $report): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);

        $data = $request->validate([
            'type' => ['required', Rule::enum(IncidentType::class)->except(IncidentType::LateSync)],
            'client_at' => ['nullable', 'date'],
            'details' => ['nullable', 'array', 'max:5'],
            'details.*' => ['nullable', 'max:200'],
        ]);

        if ($attempt->isOpen()) {
            $report(
                $attempt,
                IncidentType::from($data['type']),
                $data['details'] ?? [],
                isset($data['client_at']) ? CarbonImmutable::parse($data['client_at']) : null,
            );
        }

        return response()->json($this->clock($attempt));
    }

    /** Dépôt d'un fichier en réponse à une question. */
    public function file(Request $request, Attempt $attempt): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);

        if (! $attempt->isOpen()) {
            throw AttemptRefused::closed();
        }

        $file = $request->validate(['file' => ['required', 'file', 'max:10240', 'extensions:pdf,zip,png,jpg,jpeg,docx,txt,sql,php,java,py']])['file'];

        $media = Media::create([
            'institution_id' => $request->user()->institution_id,
            'owner_id' => $request->user()->id,
            'kind' => 'submission',
            'title' => $file->getClientOriginalName(),
            'path' => $file->store("submissions/{$attempt->id}", 'local'),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
        ]);

        return response()->json(['media_id' => $media->id, 'name' => $media->title, 'size' => $media->size]);
    }

    public function submit(Request $request, Attempt $attempt, SubmitAttempt $submit): JsonResponse
    {
        $this->authorizeCandidate($request, $attempt);
        $submit($attempt);

        return response()->json(['redirect' => route('learn.attempts.show', $attempt)]);
    }

    private function authorizeCandidate(Request $request, Attempt $attempt): void
    {
        abort_unless($attempt->user_id === $request->user()->id, 404);
    }

    /** @return array<string, mixed> */
    private function snapshot(Attempt $attempt): array
    {
        return [
            ...$this->clock($attempt),
            'answers' => $attempt->answers()->get()->map->only('question_id', 'value', 'seq'),
            'messages' => $this->messagesAfter($attempt, 0),
        ];
    }

    /**
     * Le navigateur ne compte jamais avec sa propre horloge : il part de celle-ci (C3).
     *
     * @return array<string, mixed>
     */
    private function clock(Attempt $attempt): array
    {
        return [
            'status' => $attempt->status,
            'server_now' => now()->format('Y-m-d\TH:i:s.vP'),
            'deadline_at' => $attempt->deadline_at,
        ];
    }

    /** @return array<int, mixed> */
    private function messagesAfter(Attempt $attempt, int $lastId): array
    {
        return $attempt->room_id === null ? [] : RoomMessage::where('room_id', $attempt->room_id)
            ->where('id', '>', $lastId)
            ->where('created_at', '>=', $attempt->started_at)
            ->orderBy('id')
            ->get(['id', 'body', 'created_at'])
            ->toArray();
    }
}
