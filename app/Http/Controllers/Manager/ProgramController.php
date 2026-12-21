<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Program;
use App\Domain\Catalog\Models\Semester;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Cursus, semestres et cours qui les composent (A1). */
class ProgramController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('manage/Programs', [
            'programs' => Program::with('semesters.courses:id,semester_id,title,code,cover,slug')->orderBy('title')->get()
                ->map(fn (Program $program) => [
                    ...$program->only('id', 'title', 'description', 'is_published'),
                    'semesters' => $program->semesters->map(fn (Semester $semester) => [
                        ...$semester->only('id', 'number'),
                        'starts_at' => $semester->starts_at?->toDateString(),
                        'ends_at' => $semester->ends_at?->toDateString(),
                        'courses' => $semester->courses->map->only('id', 'title', 'code', 'cover'),
                    ]),
                ]),
            'free_courses' => Course::whereNull('semester_id')->orderBy('title')->get(['id', 'title', 'code']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:1000']]);
        Program::create([...$data, 'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(4))]);

        return back();
    }

    public function update(Request $request, Program $program): RedirectResponse
    {
        $program->update($request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_published' => ['required', 'boolean'],
        ]));

        return back();
    }

    public function storeSemester(Request $request, Program $program): RedirectResponse
    {
        $program->semesters()->create([
            ...$request->validate(['starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at']]),
            'number' => (int) $program->semesters()->max('number') + 1,
        ]);

        return back();
    }

    /** Rattache un cours à un semestre, ou l'en retire. */
    public function attach(Request $request): RedirectResponse
    {
        $data = $request->validate(['course_id' => ['required', 'integer'], 'semester_id' => ['nullable', 'integer']]);
        $semester = $data['semester_id'] ? Semester::whereHas('program')->findOrFail($data['semester_id']) : null;
        Course::findOrFail($data['course_id'])->update(['semester_id' => $semester?->id]);

        return back();
    }
}
