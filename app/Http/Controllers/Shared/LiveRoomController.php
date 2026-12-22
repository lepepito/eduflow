<?php

namespace App\Http\Controllers\Shared;

use App\Domain\Content\Models\Media;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use App\Domain\Learning\Events\ProgressMade;
use App\Domain\Live\Actions\RecordAttendance;
use App\Domain\Live\Events\LiveMessagePosted;
use App\Domain\Live\Events\LiveSessionChanged;
use App\Domain\Live\Models\LiveSession;
use App\Domain\Live\Models\LiveStroke;
use App\Http\Controllers\Controller;
use App\Http\Presenters\LivePresenter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Salle d'une classe en direct (D1). L'image et le son passent de navigateur à navigateur (WebRTC) ;
 * le serveur tient la liste des présents, la discussion, le tableau et les sous-groupes.
 */
class LiveRoomController extends Controller
{
    private const MAX_STROKES = 3000;

    public function show(Request $request, LiveSession $session): Response
    {
        $user = $request->user();
        $session->load('course:id,title,slug,cover', 'group:id,name', 'host:id,name', 'recording');
        $isHost = $user->can('host', $session);

        return Inertia::render('live/Room', [
            'session' => LivePresenter::summary($session),
            'state' => LiveSessionChanged::state($session),
            'me' => ['id' => $user->id, 'name' => $user->name, 'is_host' => $isHost],
            'back' => $user->hasRole(Role::Trainer) ? route('teach.live.index', $session->course) : route('learn.courses.show', $session->course),
            'consented' => $session->attendances()->where('user_id', $user->id)->value('consented_at') !== null,
            'messages' => $this->messages($session, $isHost ? 0 : $session->roomOf($user)),
            'strokes' => $this->strokes($session, $isHost ? 0 : $session->roomOf($user)),
            'recording' => $session->recording === null ? null : ['url' => $session->recording->signedUrl($user), 'stream' => $session->recording->streamUrl($user)],
            'ice' => config('eduflow.ice_servers'),
        ]);
    }

    /** Le formateur ouvre la salle : ceux qui attendaient entrent aussitôt. */
    public function open(LiveSession $session): JsonResponse
    {
        if ($session->opened_at === null) {
            $session->update(['opened_at' => now()]);
            ActivityLog::record('live.opened', $session->course, ['title' => $session->title]);
            LiveSessionChanged::dispatch($session);
            Notification::send($session->expected()->get(), new AppNotice(
                title: 'La classe « :title » a commencé',
                body: ':name vous attend.',
                url: route('live.show', $session),
                icon: 'live',
                params: ['title' => $session->title, 'name' => $session->host->name],
            ));
        }

        return response()->json(LiveSessionChanged::state($session));
    }

    public function close(LiveSession $session): JsonResponse
    {
        if ($session->state() === 'live') {
            $session->update(['closed_at' => now(), 'breakouts' => null]);
            ActivityLog::record('live.closed', $session->course, ['title' => $session->title]);
            LiveSessionChanged::dispatch($session);
            // La présence peut rapporter un badge : le calcul se fait une fois la réponse partie.
            dispatch(fn () => User::whereIn('id', $session->attendances()->select('user_id'))->get()
                ->each(fn (User $learner) => ProgressMade::dispatch($learner, $session->course)))->afterResponse();
        }

        return response()->json(LiveSessionChanged::state($session));
    }

    /** Signe de vie : compte la présence, et redonne l'état de la classe si le WebSocket est coupé. */
    public function presence(Request $request, LiveSession $session, RecordAttendance $record): JsonResponse
    {
        $consents = $request->validate(['consents' => ['nullable', 'boolean']])['consents'] ?? null;

        if ($session->state() === 'live') {
            $record($session, $request->user(), $consents);
        }

        return response()->json(LiveSessionChanged::state($session));
    }

    /** Sous-groupes et droit d'écrire au tableau. */
    public function settings(Request $request, LiveSession $session): JsonResponse
    {
        $data = $request->validate([
            'learners_can_draw' => ['sometimes', 'boolean'],
            'breakouts' => ['sometimes', 'nullable', 'array', 'max:200'],
            'breakouts.*' => ['integer', 'between:1,12'],
        ]);
        $session->update($data);
        LiveSessionChanged::dispatch($session);

        return response()->json(LiveSessionChanged::state($session));
    }

    public function message(Request $request, LiveSession $session): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000'], 'room' => ['nullable', 'integer', 'between:0,12']]);
        $message = $session->messages()->create([
            'user_id' => $request->user()->id,
            'room' => $this->roomFor($request->user(), $session, $data['room'] ?? 0),
            'body' => $data['body'],
        ]);
        LiveMessagePosted::dispatch($message);

        return response()->json(LiveMessagePosted::data($message), 201);
    }

    /** Tableau et discussion d'une salle, quand on y entre. */
    public function room(Request $request, LiveSession $session): JsonResponse
    {
        $room = $this->roomFor($request->user(), $session, $request->integer('room'));

        return response()->json(['strokes' => $this->strokes($session, $room), 'messages' => $this->messages($session, $room)]);
    }

    public function draw(Request $request, LiveSession $session): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'room' => ['nullable', 'integer', 'between:0,12'],
            'shape.type' => ['required', 'in:path,text'],
            'shape.color' => ['required', 'in:white,yellow,blue,red,green'],
            'shape.size' => ['required', 'integer', 'between:1,80'],
            'shape.points' => ['required', 'array', 'min:2', 'max:4000'],
            'shape.points.*' => ['integer', 'between:-200,2000'],
            'shape.text' => ['required_if:shape.type,text', 'nullable', 'string', 'max:300'],
        ]);
        $room = $this->roomFor($request->user(), $session, $data['room'] ?? 0);
        abort_unless($this->canDraw($request->user(), $session, $room), 403);
        abort_if($session->strokes()->where('room', $room)->count() >= self::MAX_STROKES, 409, __('Le tableau est plein. Effacez-le avant de continuer.'));

        $session->strokes()->firstOrCreate(['id' => $data['id']], ['user_id' => $request->user()->id, 'room' => $room, 'shape' => $data['shape']]);

        return response()->json(status: 204);
    }

    /** Efface des traits, ou tout le tableau de la salle. */
    public function erase(Request $request, LiveSession $session): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:500'], 'ids.*' => ['uuid'], 'room' => ['nullable', 'integer', 'between:0,12']]);
        $user = $request->user();
        $room = $this->roomFor($user, $session, $data['room'] ?? 0);
        abort_unless($this->canDraw($user, $session, $room), 403);
        $isHost = $user->can('host', $session);
        abort_if(! isset($data['ids']) && ! $isHost, 403);

        LiveStroke::where('live_session_id', $session->id)->where('room', $room)
            ->when(isset($data['ids']), fn ($q) => $q->whereIn('id', $data['ids']))
            // Dans la salle commune, un apprenant n'efface que ce qu'il a écrit.
            ->when(! $isHost && $room === 0, fn ($q) => $q->where('user_id', $user->id))
            ->delete();

        return response()->json(status: 204);
    }

    /** Rattache l'enregistrement : il apparaît dans le cours, pour ceux qui y ont accès. */
    public function recording(Request $request, LiveSession $session): RedirectResponse|JsonResponse
    {
        $media = Media::where('owner_id', $request->user()->id)->where('kind', 'video')->findOrFail($request->validate(['media_id' => ['required', 'integer']])['media_id']);
        abort_unless($session->is_recorded, 409);
        $media->update(['title' => $session->title]);
        $session->update(['recording_id' => $media->id]);
        ActivityLog::record('live.recorded', $session->course, ['title' => $session->title]);

        return response()->json(status: 204);
    }

    /** Un apprenant reste dans la salle où il est affecté ; le formateur va où il veut. */
    private function roomFor(User $user, LiveSession $session, int $asked): int
    {
        return $user->can('host', $session) ? $asked : $session->roomOf($user);
    }

    private function canDraw(User $user, LiveSession $session, int $room): bool
    {
        return $session->state() === 'live' && ($room > 0 || $session->learners_can_draw || $user->can('host', $session));
    }

    /** @return list<array<string, mixed>> */
    private function strokes(LiveSession $session, int $room): array
    {
        return $session->strokes()->where('room', $room)->oldest()->get()
            ->map(fn (LiveStroke $stroke) => [...$stroke->only('id', 'user_id'), ...$stroke->shape])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function messages(LiveSession $session, int $room): array
    {
        return $session->messages()->where('room', $room)->with('user:id,name')->latest('id')->limit(100)->get()
            ->reverse()
            ->map(LiveMessagePosted::data(...))
            ->values()
            ->all();
    }
}
