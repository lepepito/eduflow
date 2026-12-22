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
use App\Domain\Assessment\Services\CopyPresenter;
use App\Domain\Content\Models\Media;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AttemptPresenter;
use App\Http\Requests\SaveAnswersRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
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
        abort_unless($attempt->user_id === $request->user()->id, 404);

        // Temps écoulé sans que le navigateur ait pu remettre la copie : elle est remise maintenant.
        if ($attempt->deadline_at?->isPast()) {
            $closeExpired(fn ($query) => $query->whereKey($attempt->id));
            $attempt->refresh();
        }

        if (! $attempt->isOpen()) {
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
            'state' => AttemptPresenter::snapshot($attempt),
            'links' => $this->links($attempt),
        ]);
    }

    public function save(SaveAnswersRequest $request, int $attempt, SaveAnswers $save): JsonResponse
    {
        $saved = $save($attempt, $request->answers(), $request->boolean('offline'));

        return response()->json(AttemptPresenter::saved($saved, $request->lastMessageId()));
    }

    public function incident(Request $request, Attempt $attempt, ReportIncident $report): JsonResponse
    {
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

        return response()->json(AttemptPresenter::clock($attempt));
    }

    /** Dépôt d'un fichier en réponse à une question. */
    public function file(Request $request, Attempt $attempt): JsonResponse
    {
        if (! $attempt->isOpen()) {
            throw AttemptRefused::closed();
        }

        $file = $request->validate(['file' => ['required', 'file', 'max:10240', 'extensions:pdf,zip,png,jpg,jpeg,docx,txt,sql,php,java,py']])['file'];

        $media = Media::create([
            'institution_id' => $attempt->user->institution_id,
            'owner_id' => $attempt->user_id,
            'kind' => 'submission',
            'title' => $file->getClientOriginalName(),
            'path' => $file->store("submissions/{$attempt->id}", 'local'),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
        ]);

        return response()->json(['media_id' => $media->id, 'name' => $media->title, 'size' => $media->size]);
    }

    public function submit(Attempt $attempt, SubmitAttempt $submit): JsonResponse
    {
        return response()->json(AttemptPresenter::clock($submit($attempt)));
    }

    /**
     * Les adresses signées remplacent la session pendant l'épreuve (voir routes/exam-links.php).
     *
     * @return array<string, string>
     */
    private function links(Attempt $attempt): array
    {
        return collect(['save', 'incident', 'file', 'submit'])
            ->mapWithKeys(fn (string $name) => [$name => URL::signedRoute("exam.{$name}", $attempt, absolute: false)])
            ->all();
    }
}
