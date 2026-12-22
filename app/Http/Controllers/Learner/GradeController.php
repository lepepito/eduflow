<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Grades\Enums\AppealStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Services\DisplayFormats;
use App\Http\Controllers\Controller;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class GradeController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('learn/Grades', ['courses' => $this->byCourse($request->user())]);
    }

    /** Relevé de notes en PDF (E5). */
    public function transcript(Request $request): HttpResponse
    {
        $user = $request->user()->load('institution');

        return Pdf::loadView('pdf.transcript', [
            'user' => $user,
            'courses' => $this->byCourse($user),
            'issuedAt' => now()->timezone(config('eduflow.timezone')),
            'formats' => DisplayFormats::of($user->institution),
        ])->download('releve-de-notes.pdf');
    }

    /** Recours contre une note publiée (C9). */
    public function appeal(Request $request, Grade $grade): RedirectResponse
    {
        abort_unless($grade->user_id === $request->user()->id && $grade->isPublished(), 404);
        $data = $request->validate(['message' => ['required', 'string', 'min:20', 'max:2000']]);

        if ($grade->appeals()->where('status', AppealStatus::Open)->exists()) {
            return back()->withErrors(['message' => __('Un recours est déjà en cours pour cette note.')]);
        }

        $grade->appeals()->create([...$data, 'user_id' => $request->user()->id]);
        ActivityLog::record('appeal.opened', $grade);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Recours envoyé au responsable pédagogique.')]);

        return back();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function byCourse(User $user): Collection
    {
        return Grade::published()
            ->where('user_id', $user->id)
            ->with('course', 'evaluation:id,title', 'rectifications', 'appeals')
            ->orderBy('published_at')
            ->get()
            ->groupBy('course_id')
            ->map(function (Collection $grades) {
                $course = $grades->first()->course;
                $final = $grades->firstWhere('evaluation_id', null);

                return [
                    'course' => $course->only('title', 'slug', 'code', 'cover'),
                    'pass_mark' => (float) $course->pass_mark,
                    'final' => $final === null ? null : $this->grade($final),
                    'grades' => $grades->whereNotNull('evaluation_id')->values()->map($this->grade(...)),
                ];
            })
            ->values();
    }

    /** @return array<string, mixed> */
    private function grade(Grade $grade): array
    {
        return [
            'id' => $grade->id,
            'label' => $grade->evaluation?->title,
            'value' => $grade->value,
            'attempt_id' => $grade->attempt_id,
            'published_at' => $grade->published_at,
            'rectifications' => $grade->rectifications->map->only('old_value', 'new_value', 'reason', 'created_at'),
            'appeal' => $grade->appeals->first()?->only('status', 'message', 'response', 'created_at'),
        ];
    }
}
