<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Catalog\Actions\PublishVersion;
use App\Domain\Catalog\Actions\StartNewVersion;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\CourseVersion;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Catalog\Models\Module;
use App\Domain\Catalog\Services\PublicationCheck;
use App\Domain\Learning\Rules\InvalidRule;
use App\Domain\Learning\Rules\RuleParser;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Construction d'un cours : version en brouillon, modules, ordre et publication (A1, A2). */
class ContentController extends Controller
{
    public function show(Course $course, PublicationCheck $check): Response
    {
        $version = $course->draftVersion ?? $course->currentVersion;
        $version->load('modules.lessons');

        return Inertia::render('teach/Content', [
            'course' => CourseController::header($course),
            'version' => [
                ...$version->only('id', 'number', 'status', 'published_at'),
                'is_draft' => $version->isDraft(),
            ],
            'versions' => $course->versions()->get(['id', 'number', 'status', 'published_at']),
            'modules' => $version->modules->map(fn (Module $module) => [
                ...$module->only('id', 'title', 'unlock_rule'),
                'lessons' => $module->lessons->map(fn (Lesson $lesson) => [
                    ...$lesson->only('id', 'key', 'title', 'type', 'duration_min', 'is_required'),
                    'has_rule' => ! empty($lesson->unlock_rule),
                ]),
            ]),
            'problems' => $version->isDraft() ? $check->problems($version) : [],
            'references' => self::references($course, $version),
        ]);
    }

    public function draft(Course $course, StartNewVersion $start): RedirectResponse
    {
        $start($course);

        return back();
    }

    public function publish(Course $course, PublishVersion $publish): RedirectResponse
    {
        $publish($this->draftOf($course));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Version publiée. Les apprenants la voient dès maintenant.')]);

        return back();
    }

    public function storeModule(Request $request, Course $course): RedirectResponse
    {
        $draft = $this->draftOf($course);
        $draft->modules()->create([
            ...$request->validate(['title' => ['required', 'string', 'max:150']]),
            'position' => (int) $draft->modules()->max('position') + 1,
        ]);

        return back();
    }

    public function updateModule(Request $request, Course $course, Module $module): RedirectResponse
    {
        $this->inDraft($course, $module);
        $module->update($request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'unlock_rule' => ['sometimes', 'nullable', 'array', self::validRule(...)],
        ]));

        return back();
    }

    public function destroyModule(Course $course, Module $module): RedirectResponse
    {
        $this->inDraft($course, $module);
        $module->delete();

        return back();
    }

    /** Nouvel ordre complet : liste des modules, chacun avec ses leçons. */
    public function reorder(Request $request, Course $course): RedirectResponse
    {
        $draft = $this->draftOf($course);
        $order = $request->validate([
            'modules' => ['required', 'array'],
            'modules.*.id' => ['required', 'integer'],
            'modules.*.lessons' => ['present', 'array'],
            'modules.*.lessons.*' => ['integer'],
        ])['modules'];

        $moduleIds = $draft->modules()->pluck('id');
        $lessonIds = $draft->lessons()->pluck('lessons.id');

        // Exactement les mêmes éléments, dans un autre ordre : rien ne peut être perdu ni pris à un autre cours.
        if ($moduleIds->sort()->values()->all() !== collect($order)->pluck('id')->sort()->values()->all()
            || $lessonIds->sort()->values()->all() !== collect($order)->pluck('lessons')->flatten()->sort()->values()->all()) {
            throw ValidationException::withMessages(['modules' => __('Le plan a changé entre-temps. Rechargez la page.')]);
        }

        DB::transaction(function () use ($order): void {
            foreach ($order as $position => $module) {
                Module::whereKey($module['id'])->update(['position' => $position + 1]);

                foreach ($module['lessons'] as $index => $lessonId) {
                    Lesson::whereKey($lessonId)->update(['module_id' => $module['id'], 'position' => $index + 1]);
                }
            }
        });

        return back();
    }

    /** Règle de validation : la condition doit être comprise par l'interpréteur. */
    public static function validRule(string $attribute, mixed $value, callable $fail): void
    {
        try {
            RuleParser::parse($value);
        } catch (InvalidRule $e) {
            $fail($e->getMessage());
        }
    }

    /**
     * Leçons et évaluations qu'une condition peut citer.
     *
     * @return array<string, mixed>
     */
    public static function references(Course $course, CourseVersion $version): array
    {
        return [
            'lessons' => $version->modules->flatMap(fn (Module $module) => $module->lessons
                ->map(fn (Lesson $lesson) => ['key' => $lesson->key, 'title' => $lesson->title, 'module' => $module->title]))->values(),
            'evaluations' => $course->evaluations()->orderBy('title')->get(['id', 'title', 'kind']),
        ];
    }

    private function draftOf(Course $course): CourseVersion
    {
        return $course->draftVersion ?? abort(409, 'Aucun brouillon ouvert.');
    }

    private function inDraft(Course $course, Module $module): void
    {
        abort_unless($module->course_version_id === $this->draftOf($course)->id, 404);
    }
}
