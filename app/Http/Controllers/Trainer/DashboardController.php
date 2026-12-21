<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Services\GradingQueue;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, GradingQueue $queue): Response
    {
        $user = $request->user();
        $courses = Course::taughtBy($user)->with(CoursePresenter::WITH)
            ->withCount(['enrollments as learners_count' => fn ($q) => $q->active()->visibleTo($user)])
            ->withAvg(['enrollments as progress_avg' => fn ($q) => $q->active()->visibleTo($user)], 'progress_percent')
            ->orderBy('title')
            ->get();

        return Inertia::render('teach/Dashboard', [
            'courses' => $courses->map(fn (Course $course) => [
                ...CoursePresenter::card($course),
                'learners' => $course->learners_count,
                'progress' => (int) round((float) $course->progress_avg),
                'is_published' => $course->current_version_id !== null,
            ]),
            'grading' => $queue->for($user),
            'upcoming' => Evaluation::whereIn('course_id', $courses->pluck('id'))
                ->where('kind', EvaluationKind::Exam)
                ->where('closes_at', '>', now())
                ->with('course:id,title')
                ->orderBy('opens_at')
                ->limit(4)
                ->get()
                ->map(fn (Evaluation $e) => [...$e->only('id', 'title', 'opens_at', 'closes_at'), 'course' => $e->course->title]),
            // Apprenants à relancer : inscrits, pas terminés, et sans activité depuis une semaine.
            'sleeping' => Enrollment::visibleTo($user)
                ->where('status', EnrollmentStatus::Active)
                ->where('progress_percent', '<', 100)
                ->where(fn ($q) => $q->whereNull('last_activity_at')->orWhere('last_activity_at', '<', now()->subWeek()))
                ->with('user:id,name', 'course:id,title,slug')
                ->orderBy('last_activity_at')
                ->limit(6)
                ->get()
                ->map(fn (Enrollment $e) => [
                    'id' => $e->id,
                    'name' => $e->user->name,
                    'course' => $e->course->only('title', 'slug'),
                    'percent' => $e->progress_percent,
                    'last_activity_at' => $e->last_activity_at,
                ]),
        ]);
    }
}
