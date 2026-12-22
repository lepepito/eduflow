<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Community\Models\Announcement;
use App\Domain\Grades\Models\Grade;
use App\Domain\Learning\Services\CourseOutline;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use App\Http\Presenters\LivePresenter;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, EvaluationController $evaluations): Response
    {
        $user = $request->user();
        $enrollments = $user->enrollments()
            ->where('status', '!=', EnrollmentStatus::Cancelled)
            ->with(['course' => fn ($q) => $q->with([...CoursePresenter::WITH, 'currentVersion'])])
            ->orderByDesc('last_activity_at')
            ->get();

        return Inertia::render('learn/Dashboard', [
            'resume' => $this->resume($user, $enrollments),
            'enrollments' => $enrollments->map(CoursePresenter::enrollment(...)),
            'evaluations' => $evaluations->list($user)
                ->whereIn('state', ['in_progress', 'open', 'upcoming'])
                ->where('kind.value', '!=', 'quiz')
                ->take(4)
                ->values(),
            'grades' => Grade::published()
                ->where('user_id', $user->id)
                ->with('course:id,title', 'evaluation:id,title')
                ->latest('published_at')
                ->limit(4)
                ->get()
                ->map(fn (Grade $grade) => [
                    'id' => $grade->id,
                    'label' => $grade->evaluation?->title ?? __('Note finale'),
                    'course' => $grade->course->title,
                    'value' => $grade->value,
                ]),
            'live' => LivePresenter::forLearner($user)->take(3),
            'announcements' => $this->announcements($enrollments),
        ]);
    }

    /**
     * La leçon à reprendre : la prochaine à faire dans le dernier cours ouvert.
     *
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, mixed>|null
     */
    private function resume(User $user, Collection $enrollments): ?array
    {
        $enrollment = $enrollments->first(fn (Enrollment $e) => $e->status === EnrollmentStatus::Active
            && $e->course->currentVersion !== null
            && $e->progress_percent < 100);

        if ($enrollment === null) {
            return null;
        }

        $outline = new CourseOutline($enrollment->course, $enrollment->course->currentVersion, $user);
        $lesson = $outline->nextLesson();

        return $lesson === null ? null : [
            'course' => CoursePresenter::card($enrollment->course),
            'percent' => $enrollment->progress_percent,
            'lesson' => $lesson->only('key', 'title', 'type', 'duration_min'),
            'video_position_s' => $outline->progressOf($lesson)?->video_position_s,
        ];
    }

    /**
     * Annonces de l'établissement, et de ses cours, cursus et groupes (D5).
     *
     * @param  Collection<int, Enrollment>  $enrollments
     * @return Collection<int, array<string, mixed>>
     */
    private function announcements(Collection $enrollments): Collection
    {
        $courses = $enrollments->pluck('course');

        return Announcement::with('author:id,name', 'course:id,title')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->whereNull('program_id')->whereNull('course_id')->whereNull('group_id'))
                ->orWhere(fn ($w) => $w->whereNull('group_id')->whereIn('course_id', $courses->pluck('id')))
                ->orWhereIn('group_id', $enrollments->pluck('group_id')->filter())
                ->orWhereHas('program.semesters', fn ($s) => $s->whereIn('semesters.id', $courses->pluck('semester_id')->filter())))
            ->latest()
            ->limit(4)
            ->get()
            ->map(fn (Announcement $a) => [
                ...$a->only('id', 'title', 'body', 'created_at'),
                'author' => $a->author->name,
                'course' => $a->course?->title,
            ]);
    }
}
