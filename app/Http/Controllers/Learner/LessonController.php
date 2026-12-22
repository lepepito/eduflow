<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Catalog\Enums\LessonType;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Content\Models\VideoNote;
use App\Domain\Learning\Actions\RecordLessonActivity;
use App\Domain\Learning\Services\CourseOutline;
use App\Domain\Learning\Services\DatabaseLearnerFacts;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use App\Http\Presenters\EvaluationPresenter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LessonController extends Controller
{
    public function __construct(private readonly RecordLessonActivity $record) {}

    public function show(Request $request, Course $course, string $key): Response
    {
        $user = $request->user();
        [$lesson, $outline] = $this->find($user, $course, $key);
        $isUnlocked = $outline->isUnlocked($lesson);

        // Une leçon préparée d'avance, ou gardée pour plus tard, n'est pas encore une leçon ouverte.
        if ($isUnlocked && $request->header('Purpose') !== 'prefetch') {
            ($this->record)($user, $course, $lesson);
        }

        $lessons = $course->currentVersion->modules->flatMap->lessons->values();
        $index = $lessons->search(fn (Lesson $l) => $l->key === $lesson->key);
        $neighbour = fn (int $i) => $lessons->get($i)?->only('key', 'title');

        return Inertia::render('learn/Lesson', [
            'course' => CoursePresenter::card($course),
            'modules' => $outline->modules(),
            'percent' => $outline->percent(),
            'lesson' => [
                ...$lesson->only('key', 'title', 'type', 'duration_min'),
                'module' => $lesson->module->title,
                'completed' => $outline->isCompleted($lesson),
                'unlocked' => $isUnlocked,
                'lock' => $isUnlocked ? null : $outline->explainLock($lesson),
                // Le contenu d'une leçon verrouillée ne quitte pas le serveur.
                'content' => $isUnlocked ? $lesson->content : null,
                'video_position_s' => $outline->progressOf($lesson)->video_position_s ?? 0,
            ],
            'media' => $isUnlocked ? $this->media($lesson, $user) : null,
            'quiz' => $isUnlocked ? $this->quiz($lesson, $user) : null,
            'previous' => $index > 0 ? $neighbour($index - 1) : null,
            'next' => $neighbour($index + 1),
        ]);
    }

    /** Signal envoyé toutes les 10 secondes : temps passé et position de la vidéo (A4). */
    public function activity(Request $request, Course $course, string $key): JsonResponse
    {
        $data = $request->validate([
            'seconds' => ['required', 'integer', 'min:0', 'max:60'],
            'position' => ['nullable', 'numeric', 'min:0'],
        ]);

        [$lesson, $outline] = $this->find($request->user(), $course, $key);
        abort_unless($outline->isUnlocked($lesson), 403);

        // Une vidéo est vue quand il ne reste que le générique.
        $duration = $lesson->media?->duration_s;
        $isWatched = $lesson->type === LessonType::Video && $duration && ($data['position'] ?? 0) >= $duration * 0.92;

        $progress = ($this->record)($request->user(), $course, $lesson, $data['seconds'], $data['position'] ?? null, $isWatched);

        return response()->json(['completed' => $progress->completed_at !== null]);
    }

    public function complete(Request $request, Course $course, string $key): RedirectResponse
    {
        [$lesson, $outline] = $this->find($request->user(), $course, $key);
        // Un quiz se termine en le réussissant, pas en cliquant.
        abort_unless($outline->isUnlocked($lesson) && $lesson->type !== LessonType::Quiz, 403);

        ($this->record)($request->user(), $course, $lesson, completed: true);

        return back();
    }

    /** @return array{0: Lesson, 1: CourseOutline} */
    private function find(User $user, Course $course, string $key): array
    {
        abort_unless($user->isEnrolledIn($course) && $course->currentVersion !== null, 404);

        $outline = new CourseOutline($course, $course->currentVersion, $user);
        $lesson = $course->currentVersion->modules->flatMap->lessons->firstWhere('key', $key);
        abort_if($lesson === null, 404);
        $lesson->loadMissing('media', 'evaluation');

        return [$lesson, $outline];
    }

    /** @return array<string, mixed>|null */
    private function media(Lesson $lesson, User $user): ?array
    {
        $media = $lesson->media;

        return $media === null ? null : [
            'id' => $media->id,
            'kind' => $media->kind,
            'title' => $media->title,
            'url' => $media->signedUrl($user),
            'stream' => $media->streamUrl($user),
            'watermark' => $media->watermark($user),
            'download' => $media->kind === 'document' && ! $media->is_protected ? $media->signedUrl($user, download: true) : null,
            'credit' => $media->credit,
            'license' => $media->license->value,
            'duration_s' => $media->duration_s,
            'captions' => $media->captions,
            'chapters' => $media->chapters()->get(['at_seconds', 'title']),
            'notes' => VideoNote::where('media_id', $media->id)
                ->where('user_id', $user->id)
                ->orderBy('at_seconds')
                ->get(['id', 'at_seconds', 'body']),
        ];
    }

    /** @return array<string, mixed>|null */
    private function quiz(Lesson $lesson, User $user): ?array
    {
        $evaluation = $lesson->evaluation;

        if ($evaluation === null) {
            return null;
        }

        $attempts = Attempt::where('evaluation_id', $evaluation->id)->where('user_id', $user->id)->latest('id')->get();

        return [
            ...EvaluationPresenter::forLearner($evaluation, $attempts, new DatabaseLearnerFacts($user), false),
            'pass_score' => (float) $evaluation->pass_score,
            'history' => $attempts->map(fn (Attempt $a) => $a->only('id', 'number', 'score', 'status', 'submitted_at')),
        ];
    }
}
