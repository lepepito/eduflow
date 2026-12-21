<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Grades\Actions\RectifyGrade;
use App\Domain\Grades\Enums\AppealStatus;
use App\Domain\Grades\Models\Appeal;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Recours des apprenants contre une note publiée (C9). */
class AppealController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('manage/Appeals', [
            'appeals' => Appeal::whereHas('grade')
                ->with('user:id,name', 'handler:id,name', 'grade.course:id,title,slug,institution_id', 'grade.evaluation:id,title', 'grade.attempt:id,evaluation_id,anonymous_code')
                ->orderByRaw("status = 'open' desc")
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn (Appeal $appeal) => [
                    ...$appeal->only('id', 'message', 'status', 'response', 'created_at', 'handled_at'),
                    'learner' => $appeal->user->name,
                    'handler' => $appeal->handler?->name,
                    'grade' => $appeal->grade->only('id', 'value'),
                    'evaluation' => $appeal->grade->evaluation->title ?? __('Note finale'),
                    'course' => $appeal->grade->course->title,
                    'copy' => $appeal->grade->attempt?->anonymous_code,
                ]),
        ]);
    }

    /** Accepter un recours rectifie la note, avec la même trace qu'une rectification ordinaire. */
    public function update(Request $request, Appeal $appeal, RectifyGrade $rectify): RedirectResponse
    {
        abort_unless($appeal->grade !== null && $appeal->status === AppealStatus::Open, 404);
        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'response' => ['required', 'string', 'min:10', 'max:1000'],
            'value' => ['required_if:decision,accepted', 'nullable', 'numeric', 'min:0', 'max:20'],
        ]);

        DB::transaction(function () use ($appeal, $data, $rectify, $request): void {
            $appeal->update([
                'status' => $data['decision'],
                'response' => $data['response'],
                'handled_by' => $request->user()->id,
                'handled_at' => now(),
            ]);
            ActivityLog::record("appeal.{$data['decision']}", $appeal->grade, ['learner' => $appeal->user->name]);

            if ($data['decision'] === AppealStatus::Accepted->value) {
                $rectify($appeal->grade, round((float) $data['value'], 2), 'Recours accepté. '.$data['response'], $request->user());
            }
        });

        // Une rectification prévient déjà l'apprenant.
        if ($data['decision'] === AppealStatus::Rejected->value) {
            $appeal->user->notify(new AppNotice(title: __('Réponse à votre recours'), body: $data['response'], url: route('learn.grades'), icon: 'grade'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Réponse envoyée.')]);

        return back();
    }
}
