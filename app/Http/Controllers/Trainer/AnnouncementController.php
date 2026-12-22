<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Catalog\Models\Course;
use App\Domain\Community\Actions\PublishAnnouncement;
use App\Domain\Community\Models\Announcement;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Annonces d'un formateur : à l'un de ses groupes, ou à tout le cours s'il en est l'auteur (D5). */
class AnnouncementController extends Controller
{
    public function store(Request $request, Course $course, PublishAnnouncement $publish): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
            'group_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $group = isset($data['group_id']) ? $course->groups()->where('trainer_id', $user->id)->findOrFail($data['group_id']) : null;
        abort_if($group === null && $user->cannot('update', $course), 403);

        $count = $publish($user, $data['title'], $data['body'], $group ?? $course);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} Annonce publiée.|{1} Annonce envoyée à :count apprenant.|[2,*] Annonce envoyée à :count apprenants.', $count)]);

        return back();
    }

    public function destroy(Request $request, Course $course, Announcement $announcement): RedirectResponse
    {
        abort_unless($announcement->course_id === $course->id && $announcement->author_id === $request->user()->id, 404);
        $announcement->delete();

        return back();
    }
}
