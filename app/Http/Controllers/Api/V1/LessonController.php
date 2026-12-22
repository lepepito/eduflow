<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Enums\LessonType;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Content\Models\VideoChapter;
use App\Domain\Learning\Actions\RecordLessonActivity;
use App\Domain\Learning\Services\CourseOutline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Leçons d'un cours suivi : sommaire, contenu et progression (A2, A4). */
class LessonController extends ApiController
{
    public function index(Request $request, Course $course): JsonResponse
    {
        $outline = $this->outline($request, $course);

        return response()->json(['data' => ['progress_percent' => $outline->percent(), 'next' => $outline->nextLesson()?->only('key', 'title'), 'modules' => $outline->modules()]]);
    }

    public function show(Request $request, Course $course, string $key): JsonResponse
    {
        $outline = $this->outline($request, $course);
        $lesson = $this->find($course, $key);
        $this->ensureUnlocked($outline, $lesson);
        $lesson->loadMissing('media.chapters');
        $media = $lesson->media;

        return response()->json(['data' => [
            ...$lesson->only('key', 'title', 'type', 'duration_min', 'content', 'evaluation_id'),
            'completed' => $outline->isCompleted($lesson),
            'video_position_s' => (float) ($outline->progressOf($lesson)->video_position_s ?? 0),
            'media' => $media === null ? null : [
                ...$media->only('id', 'kind', 'title', 'duration_s', 'captions', 'credit'),
                'license' => $media->license,
                'url' => $media->signedUrl($request->user()),
                'stream_url' => $media->streamUrl($request->user()),
                'is_protected' => $media->isReadOnline(),
                'chapters' => $media->chapters->map(fn (VideoChapter $c) => $c->only('at_seconds', 'title')),
            ],
        ]]);
    }

    /** Temps passé, position de lecture, ou fin d'une leçon. */
    public function activity(Request $request, Course $course, string $key, RecordLessonActivity $record): JsonResponse
    {
        $data = $request->validate([
            'seconds' => ['required', 'integer', 'between:0,60'],
            'position' => ['nullable', 'numeric', 'min:0'],
            'completed' => ['sometimes', 'boolean'],
        ]);
        $outline = $this->outline($request, $course);
        $lesson = $this->find($course, $key);
        $this->ensureUnlocked($outline, $lesson);
        // Un quiz se termine en le réussissant.
        abort_if(($data['completed'] ?? false) && $lesson->type === LessonType::Quiz, 409, __('Un quiz se termine en le réussissant.'));

        $progress = $record($request->user(), $course, $lesson, $data['seconds'], $data['position'] ?? null, $data['completed'] ?? false);

        return response()->json(['data' => ['completed' => $progress->completed_at !== null, 'time_spent_s' => $progress->time_spent_s, 'video_position_s' => (float) $progress->video_position_s]]);
    }

    private function outline(Request $request, Course $course): CourseOutline
    {
        abort_unless($request->user()->isEnrolledIn($course) && $course->currentVersion !== null, 404);

        return new CourseOutline($course, $course->currentVersion, $request->user());
    }

    private function find(Course $course, string $key): Lesson
    {
        return $course->currentVersion->modules->flatMap->lessons->firstWhere('key', $key) ?? abort(404);
    }

    private function ensureUnlocked(CourseOutline $outline, Lesson $lesson): void
    {
        abort_unless($outline->isUnlocked($lesson), 409, __('Leçon verrouillée : ses prérequis ne sont pas remplis.'));
    }
}
