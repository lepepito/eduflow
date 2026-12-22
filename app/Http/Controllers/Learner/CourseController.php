<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Learning\Models\Badge;
use App\Domain\Learning\Services\CourseOutline;
use App\Domain\Learning\Services\Remediation;
use App\Domain\Learning\Services\Scoreboard;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use App\Http\Presenters\LivePresenter;
use App\Models\User;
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

    public function show(Request $request, Course $course, EvaluationController $evaluations, Remediation $remediation, Scoreboard $scoreboard): Response|RedirectResponse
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
                'trainer_id' => $enrollment->group->trainer_id ?? $course->owner_id,
                'ends_at' => $enrollment->ends_at,
            ],
            'modules' => $outline->modules(),
            'next' => $outline->nextLesson()?->only('key', 'title'),
            'evaluations' => $evaluations->list($user, $course)->where('kind.value', '!=', 'quiz')->values(),
            'live' => LivePresenter::forLearner($user, $course->id),
            'grading' => $course->gradingComponents()->get(['label', 'weight']),
            'pass_mark' => (float) $course->pass_mark,
            'advice' => $remediation->in($course, $user)->take(3),
            'rewards' => $course->points === null ? null : $this->rewards($user, $course, $scoreboard),
        ]);
    }

    /** @return array<string, mixed> */
    private function rewards(User $user, Course $course, Scoreboard $scoreboard): array
    {
        $counts = $scoreboard->counts($user, $course);
        $total = $scoreboard->total($course, $counts);

        return [
            'total' => $total,
            'points' => $course->points ?? [],
            'badges' => $course->badges()->with(['holders' => fn ($q) => $q->whereKey($user->id)])->orderBy('threshold')->get()
                ->map(fn (Badge $badge) => [
                    ...$badge->only('id', 'title', 'criterion', 'threshold', 'icon', 'tone'),
                    'reached' => min($badge->threshold, $badge->criterion === 'points' ? $total : $counts[$badge->criterion]),
                    'awarded_at' => $badge->holders->first()?->getRelationValue('pivot')->awarded_at,
                ])
                ->sortBy(fn (array $badge) => $badge['awarded_at'] === null)
                ->values(),
        ];
    }
}
