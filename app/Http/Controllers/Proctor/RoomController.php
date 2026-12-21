<?php

namespace App\Http\Controllers\Proctor;

use App\Domain\Assessment\Actions\AdjustTime;
use App\Domain\Assessment\Actions\CloseExpiredAttempts;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Events\RoomMessagePosted;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\ActivityLog;
use App\Http\Controllers\Controller;
use App\Http\Presenters\RoomPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Salle de surveillance en direct (C6). */
class RoomController extends Controller
{
    public function index(Request $request): Response
    {
        $rooms = ExamRoom::where('proctor_id', $request->user()->id)
            ->whereHas('evaluation')
            ->with('evaluation.course:id,title,cover,institution_id')
            ->withCount(['attempts', 'attempts as open_count' => fn ($q) => $q->where('status', AttemptStatus::InProgress)])
            ->get()
            ->sortByDesc('evaluation.opens_at')
            ->map(RoomPresenter::summary(...))
            ->groupBy('window');

        // Un formateur n'a cette page que s'il est désigné surveillant d'une salle.
        abort_if($rooms->isEmpty() && ! $request->user()->hasRole(Role::Proctor), 403);

        return Inertia::render('proctor/Dashboard', [
            'open' => $rooms->get('open', []),
            'upcoming' => $rooms->has('upcoming') ? $rooms['upcoming']->reverse()->values() : [],
            'closed' => $rooms->has('closed') ? $rooms['closed']->take(10)->values() : [],
        ]);
    }

    public function show(ExamRoom $room, CloseExpiredAttempts $closeExpired): Response
    {
        $closeExpired(fn ($query) => $query->where('room_id', $room->id));

        return Inertia::render('proctor/Room', [
            'room' => RoomPresenter::summary($room->load('evaluation.course')),
            'state' => RoomPresenter::state($room),
        ]);
    }

    /** Même photographie en JSON : la page se tient à jour même sans WebSocket. */
    public function state(ExamRoom $room, CloseExpiredAttempts $closeExpired): JsonResponse
    {
        $closeExpired(fn ($query) => $query->where('room_id', $room->id));

        return response()->json(RoomPresenter::state($room));
    }

    /** Temps additionnel, pour un candidat ou pour toute la salle. */
    public function time(Request $request, ExamRoom $room, AdjustTime $adjust): JsonResponse
    {
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'between:1,120'],
            'attempt_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $attempt = isset($data['attempt_id']) ? $this->find($room, $data['attempt_id']) : null;

        $adjust($room, $request->user(), $data['minutes'] * 60, $attempt, $data['reason'] ?? null);

        return response()->json(RoomPresenter::state($room));
    }

    public function message(Request $request, ExamRoom $room): JsonResponse
    {
        $message = $room->messages()->create([
            ...$request->validate(['body' => ['required', 'string', 'max:500']]),
            'author_id' => $request->user()->id,
        ]);
        RoomMessagePosted::dispatch($message);
        ActivityLog::record('exam.message_posted', $room->evaluation, ['room' => $room->name, 'body' => $message->body]);

        return response()->json(RoomPresenter::state($room));
    }

    /** Remise d'autorité, en cas de fraude avérée ou d'abandon. Le motif reste au journal. */
    public function submit(Request $request, ExamRoom $room, SubmitAttempt $submit): JsonResponse
    {
        $data = $request->validate(['attempt_id' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:255']]);
        $attempt = $this->find($room, $data['attempt_id']);

        $submit($attempt, SubmitAttempt::BY_PROCTOR);
        ActivityLog::record('exam.submitted_by_proctor', $attempt, ['candidate' => $attempt->user->name, 'reason' => $data['reason']]);

        return response()->json(RoomPresenter::state($room));
    }

    private function find(ExamRoom $room, int $id): Attempt
    {
        return $room->attempts()->findOrFail($id);
    }
}
