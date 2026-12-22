<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Learning\Actions\AwardBadges;
use App\Domain\Learning\Models\Badge;
use App\Domain\Learning\Services\Scoreboard;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Points et badges d'un cours (E3). */
class RewardController extends Controller
{
    public function update(Request $request, Course $course): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'points' => ['required', 'array:'.implode(',', array_keys(Scoreboard::DEFAULTS))],
            'points.*' => ['required', 'integer', 'between:0,1000'],
            'badges' => ['present', 'array', 'max:20'],
            'badges.*.id' => ['nullable', 'integer', Rule::exists('badges', 'id')->where('course_id', $course->id)],
            'badges.*.title' => ['required', 'string', 'max:60'],
            'badges.*.criterion' => ['required', Rule::in(Badge::CRITERIA)],
            'badges.*.threshold' => ['required', 'integer', 'between:1,100000'],
            'badges.*.icon' => ['required', Rule::in(Badge::ICONS)],
            'badges.*.tone' => ['required', Rule::in(Badge::TONES)],
        ]);

        DB::transaction(function () use ($course, $data): void {
            $course->update(['points' => $data['is_enabled'] ? array_map(intval(...), $data['points']) : null]);
            $course->badges()->whereNotIn('id', array_filter(array_column($data['badges'], 'id')))->delete();

            foreach ($data['badges'] as $badge) {
                $course->badges()->updateOrCreate(['id' => $badge['id'] ?? null], Arr::except($badge, 'id'));
            }
        });

        // Ceux qui remplissent déjà les nouvelles conditions reçoivent leur badge, sans faire attendre le formateur.
        dispatch(fn () => $course->enrollments()->active()->with('user')
            ->each(fn (Enrollment $enrollment) => app(AwardBadges::class)($enrollment->user, $course)))->afterResponse();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Points et badges enregistrés.')]);

        return back();
    }
}
