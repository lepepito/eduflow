<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Program;
use App\Domain\Community\Actions\PublishAnnouncement;
use App\Domain\Community\Models\Announcement;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function store(Request $request, PublishAnnouncement $publish): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
            'target' => ['required', 'regex:/^(all|(course|program):\d+)$/'],
        ]);
        [$kind, $id] = [...explode(':', $data['target']), null];

        $count = $publish($request->user(), $data['title'], $data['body'], match ($kind) {
            'course' => Course::findOrFail($id),
            'program' => Program::findOrFail($id),
            default => null,
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} Annonce publiée.|{1} Annonce envoyée à :count apprenant.|[2,*] Annonce envoyée à :count apprenants.', $count)]);

        return back();
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();

        return back();
    }
}
