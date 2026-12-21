<?php

namespace App\Http\Controllers\Public;

use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Program;
use App\Domain\Commerce\Models\Offer;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'subject' => ['nullable', 'string', 'max:100'],
            'price' => ['nullable', 'in:free,paid'],
        ]);

        $courses = Course::listed()
            ->with(CoursePresenter::WITH)
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w
                ->where('title', 'like', "%{$q}%")
                ->orWhere('summary', 'like', "%{$q}%")
                ->orWhere('code', 'like', "%{$q}%")))
            ->when($filters['subject'] ?? null, fn ($query, $subject) => $query->where('subject', $subject))
            ->when(($filters['price'] ?? null) === 'free', fn ($query) => $query->where('price_cents', 0))
            ->when(($filters['price'] ?? null) === 'paid', fn ($query) => $query->where('price_cents', '>', 0))
            ->orderBy('title')
            ->get();

        return Inertia::render('public/Catalog', [
            'courses' => $courses->map(CoursePresenter::card(...)),
            'subjects' => Course::listed()->whereNotNull('subject')->distinct()->orderBy('subject')->pluck('subject'),
            'filters' => $filters,
            'programs' => Program::where('is_published', true)
                ->with(['semesters.courses' => fn ($q) => $q->whereNotNull('current_version_id')])
                ->get()
                ->map(fn (Program $program) => [
                    'title' => $program->title,
                    'description' => $program->description,
                    'semesters' => $program->semesters->map(fn ($semester) => [
                        'number' => $semester->number,
                        'courses' => $semester->courses->map->only('slug', 'title', 'code', 'cover'),
                    ]),
                ]),
            'offers' => Offer::where('is_active', true)->with('courses:id,title,slug')->orderBy('price_cents')->get()
                ->map(fn (Offer $offer) => [
                    ...$offer->only('id', 'kind', 'title', 'description', 'price_cents', 'interval'),
                    'courses' => $offer->courses->pluck('title'),
                ]),
        ]);
    }

    public function show(Request $request, Course $course): Response
    {
        abort_unless($course->current_version_id !== null, 404);

        $course->load(...CoursePresenter::WITH);
        $course->load('currentVersion.modules.lessons', 'semester.program');
        $user = $request->user();
        $enrollment = $user?->enrollments()->where('course_id', $course->id)->first();

        return Inertia::render('public/Course', [
            'course' => [
                ...CoursePresenter::card($course),
                'seats_left' => $course->seatsLeft(),
                'program' => $course->semester === null ? null : [
                    'title' => $course->semester->program->title,
                    'semester' => $course->semester->number,
                ],
                'has_certificate' => $course->gradingComponents()->exists(),
            ],
            'modules' => $course->currentVersion->modules->map(fn ($module) => [
                'title' => $module->title,
                'lessons' => $module->lessons->map->only('title', 'type', 'duration_min'),
            ]),
            'enrollment' => $enrollment === null || $enrollment->status === EnrollmentStatus::Cancelled
                ? null
                : ['status' => $enrollment->status, 'waitlist_position' => $enrollment->waitlist_position],
        ]);
    }
}
