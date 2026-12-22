<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Models\Question;
use App\Domain\Catalog\Enums\LessonType;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Catalog\Models\Module;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Services\ChapterList;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Éditeur d'une leçon du brouillon (B1). Le contenu est enregistré pendant la frappe. */
class LessonController extends Controller
{
    public function store(Request $request, Course $course, Module $module): RedirectResponse
    {
        abort_unless($module->course_version_id === $course->draftVersion?->id, 404);
        $lesson = $module->lessons()->create([
            ...$request->validate(['title' => ['required', 'string', 'max:150'], 'type' => ['required', Rule::enum(LessonType::class)]]),
            'position' => (int) $module->lessons()->max('position') + 1,
        ]);

        return redirect()->route('teach.lessons.edit', [$course, $lesson]);
    }

    public function edit(Request $request, Course $course, Lesson $lesson): Response
    {
        $this->inDraft($course, $lesson);
        $version = $course->draftVersion->load('modules.lessons');
        $media = $lesson->media;

        return Inertia::render('teach/LessonEditor', [
            'course' => CourseController::header($course),
            'lesson' => [
                ...$lesson->only('id', 'key', 'title', 'type', 'content', 'evaluation_id', 'duration_min', 'is_required', 'unlock_rule', 'themes'),
                'module' => $lesson->module->title,
            ],
            'media' => $media === null ? null : [
                ...$media->only('id', 'kind', 'title', 'size', 'duration_s', 'captions', 'is_protected', 'license', 'credit', 'is_shared'),
                'is_mine' => $media->owner_id === $request->user()->id,
                'watermark' => $media->watermark($request->user()),
                ...MediaController::streaming($media),
                'url' => $media->signedUrl($request->user()),
                'stream' => $media->streamUrl($request->user()),
                'chapters' => ChapterList::format($media->chapters),
            ],
            'library' => Media::usableBy($request->user())->latest()->get(['id', 'title', 'kind']),
            'quizzes' => $course->evaluations()->where('kind', EvaluationKind::Quiz)->orderBy('title')->get(['id', 'title']),
            'references' => ContentController::references($course, $version),
            'themes' => Question::whereRelation('bank', 'course_id', $course->id)->where('is_active', true)->distinct()->orderBy('theme')->pluck('theme')->filter()->values(),
        ]);
    }

    public function update(Request $request, Course $course, Lesson $lesson): JsonResponse
    {
        $this->inDraft($course, $lesson);
        $lesson->update($request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'content' => ['sometimes', 'nullable', 'array'],
            'media_id' => ['sometimes', 'nullable', Rule::in(Media::usableBy($request->user())->pluck('id'))],
            'evaluation_id' => ['sometimes', 'nullable', Rule::exists('evaluations', 'id')->where('course_id', $course->id)],
            'duration_min' => ['sometimes', 'integer', 'min:1', 'max:600'],
            'is_required' => ['sometimes', 'boolean'],
            'unlock_rule' => ['sometimes', 'nullable', 'array', ContentController::validRule(...)],
            'themes' => ['sometimes', 'nullable', 'array', 'max:20'],
            'themes.*' => ['string', 'max:100'],
        ]));

        return response()->json(['saved_at' => now()]);
    }

    public function destroy(Course $course, Lesson $lesson): RedirectResponse
    {
        $this->inDraft($course, $lesson);
        $lesson->delete();

        return redirect()->route('teach.content.show', $course);
    }

    private function inDraft(Course $course, Lesson $lesson): void
    {
        abort_unless($course->draftVersion !== null && $lesson->module->course_version_id === $course->draftVersion->id, 404);
    }
}
