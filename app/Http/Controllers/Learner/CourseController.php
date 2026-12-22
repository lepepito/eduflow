<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Learning\Services\CourseOutline;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use App\Http\Presenters\LivePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CourseController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('learn/Courses', [
            'enrollments' => $request->user()->enrollments()
                ->where('status', '!=', EnrollmentStatus::Cancelled)
                ->with(['course' => fn ($q) => $q->with(CoursePresenter::WITH)])
                ->orderByDesc('last_activity_at')
                ->get()
                ->map(CoursePresenter::enrollment(...)),
        ]);
    }

    public function show(Request $request, Course $course, EvaluationController $evaluations): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->isEnrolledIn($course) || $course->currentVersion === null) {
            return redirect()->route('catalog.show', $course);
        }

        $outline = new CourseOutline($course, $course->currentVersion, $user);
        $enrollment = $user->enrollments()->where('course_id', $course->id)->with('group.trainer:id,name')->sole();

        return Inertia::render('learn/Course', [
            'course' => CoursePresenter::card($course->load(CoursePresenter::WITH)),
            'enrollment' => [
                'percent' => $enrollment->progress_percent,
                'group' => $enrollment->group?->name,
                'trainer' => $enrollment->group?->trainer->name,
                'ends_at' => $enrollment->ends_at,
            ],
            'modules' => $outline->modules(),
            'next' => $outline->nextLesson()?->only('key', 'title'),
            'evaluations' => $evaluations->list($user, $course)->where('kind.value', '!=', 'quiz')->values(),
            'live' => LivePresenter::forLearner($user, $course->id),
            'grading' => $course->gradingComponents()->get(['label', 'weight']),
            'pass_mark' => (float) $course->pass_mark,
        ]);
    }
}
