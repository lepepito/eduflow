<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Actions\CreateCourse;
use App\Domain\Catalog\Enums\AssessmentMode;
use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Models\Grade;
use App\Domain\Grades\Models\GradingComponent;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Learning\Services\Scoreboard;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CourseController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('teach/Courses', [
            'courses' => Course::taughtBy($user)->with(CoursePresenter::WITH)
                ->withCount(['enrollments as learners_count' => fn ($q) => $q->active()->visibleTo($user)])
                ->withExists('draftVersion')
                ->orderBy('title')
                ->get()
                ->map(fn (Course $course) => [
                    ...CoursePresenter::card($course),
                    'learners' => $course->learners_count,
                    'is_mine' => $course->owner_id === $user->id,
                    'is_published' => $course->current_version_id !== null,
                    'has_draft' => $course->draft_version_exists,
                ]),
            'covers' => Course::COVERS,
        ]);
    }

    public function store(Request $request, CreateCourse $create): RedirectResponse
    {
        $course = $create($request->user(), $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:20'],
            'subject' => ['nullable', 'string', 'max:100'],
            'cover' => ['required', Rule::in(Course::COVERS)],
        ]));

        return redirect()->route('teach.content.show', $course);
    }

    public function edit(Course $course): Response
    {
        return Inertia::render('teach/Settings', [
            'course' => self::header($course),
            'settings' => [
                ...$course->only('title', 'code', 'summary', 'subject', 'cover', 'hours', 'capacity', 'price_cents', 'is_listed'),
                'pass_mark' => (float) $course->pass_mark,
                'assessment_mode' => $course->assessment_mode,
            ],
            'covers' => Course::COVERS,
            'components' => $course->gradingComponents()->get(['kind', 'evaluation_id', 'label', 'weight']),
            'evaluations' => $course->evaluations()->where('status', EvaluationStatus::Ready)->get(['id', 'title', 'kind']),
            'rewards' => [
                'is_enabled' => $course->points !== null,
                'points' => $course->points ?? Scoreboard::DEFAULTS,
                'badges' => $course->badges()->withCount('holders')->orderBy('id')->get(['id', 'title', 'criterion', 'threshold', 'icon', 'tone']),
            ],
            // Une formule ne change plus une fois des notes finales publiées avec elle.
            'formula_locked' => Grade::finals()->published()->where('course_id', $course->id)->exists(),
        ]);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:20'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'subject' => ['nullable', 'string', 'max:100'],
            'cover' => ['required', Rule::in(Course::COVERS)],
            'hours' => ['required', 'integer', 'min:0', 'max:1000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'price_cents' => ['required', 'integer', 'min:0'],
            'is_listed' => ['required', 'boolean'],
            'pass_mark' => ['required', 'numeric', 'min:0', 'max:20'],
            'assessment_mode' => ['required', Rule::enum(AssessmentMode::class)],
        ]);

        $course->update($data);
        ActivityLog::record('course.updated', $course, ['changed' => array_keys($course->getChanges())]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Réglages enregistrés.')]);

        return back();
    }

    /** Formule de la note finale : des évaluations et la participation, chacune avec son poids (§6). */
    public function formula(Request $request, Course $course): RedirectResponse
    {
        abort_if(Grade::finals()->published()->where('course_id', $course->id)->exists(), 409);

        $components = $request->validate([
            'components' => ['present', 'array', 'max:20'],
            'components.*.kind' => ['required', 'in:evaluation,participation'],
            'components.*.evaluation_id' => ['nullable', 'required_if:components.*.kind,evaluation', Rule::exists('evaluations', 'id')->where('course_id', $course->id)],
            'components.*.label' => ['required', 'string', 'max:100'],
            'components.*.weight' => ['required', 'numeric', 'min:0.5', 'max:100'],
        ])['components'];

        DB::transaction(function () use ($course, $components): void {
            $course->gradingComponents()->delete();
            GradingComponent::insert(array_map(fn (array $c) => [
                'course_id' => $course->id,
                'kind' => $c['kind'],
                'evaluation_id' => $c['kind'] === 'evaluation' ? $c['evaluation_id'] : null,
                'label' => $c['label'],
                'weight' => $c['weight'],
            ], $components));
            ActivityLog::record('course.formula_updated', $course, ['components' => count($components)]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Formule enregistrée.')]);

        return back();
    }

    /**
     * En-tête commun aux pages d'un cours.
     *
     * @return array<string, mixed>
     */
    public static function header(Course $course): array
    {
        return [
            ...$course->only('title', 'slug', 'code', 'cover'),
            'is_mine' => $course->owner_id === request()->user()->id,
            'is_published' => $course->current_version_id !== null,
            'evaluations' => Evaluation::where('course_id', $course->id)->count(),
        ];
    }
}
