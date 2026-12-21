<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Catalog\Models\Program;
use App\Domain\Community\Models\Announcement;
use App\Domain\Identity\Notifications\AppNotice;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Annonces à tout l'établissement, à un cursus ou à un cours (D5). */
class AnnouncementController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('manage/Announcements', [
            'announcements' => Announcement::with('author:id,name', 'course:id,title', 'program:id,title')->latest()->limit(50)->get()
                ->map(fn (Announcement $a) => [
                    ...$a->only('id', 'title', 'body', 'created_at'),
                    'author' => $a->author->name,
                    'target' => $a->course->title ?? $a->program?->title,
                ]),
            'courses' => Course::orderBy('title')->get(['id', 'title']),
            'programs' => Program::orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
            'target' => ['required', 'regex:/^(all|(course|program):\d+)$/'],
        ]);
        [$kind, $id] = [...explode(':', $data['target']), null];
        $course = $kind === 'course' ? Course::findOrFail($id) : null;
        $program = $kind === 'program' ? Program::findOrFail($id) : null;

        Announcement::create([
            'author_id' => $request->user()->id,
            'course_id' => $course?->id,
            'program_id' => $program?->id,
            'title' => $data['title'],
            'body' => $data['body'],
        ]);

        $learners = Enrollment::active()->whereHas('course')
            ->when($course, fn ($q) => $q->where('course_id', $course->id))
            ->when($program, fn ($q) => $q->whereRelation('course.semester', 'program_id', $program->id))
            ->distinct()
            ->pluck('user_id');
        Notification::send(User::findMany($learners), new AppNotice(title: $data['title'], body: Str::limit($data['body'], 140), url: route('learn.dashboard'), icon: 'announcement'));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} Annonce publiée.|{1} Annonce envoyée à :count apprenant.|[2,*] Annonce envoyée à :count apprenants.', $learners->count())]);

        return back();
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();

        return back();
    }
}
