<?php

namespace App\Http\Controllers\Public;

use App\Domain\Catalog\Models\Course;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('public/Home', [
            'courses' => Course::listed()
                ->with(CoursePresenter::WITH)
                ->withCount('enrollments')
                ->orderByDesc('enrollments_count')
                ->limit(4)
                ->get()
                ->map(CoursePresenter::card(...)),
        ]);
    }
}
