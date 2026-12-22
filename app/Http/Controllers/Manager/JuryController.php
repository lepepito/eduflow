<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\SimilarityFlag;
use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Actions\PublishGrades;
use App\Domain\Grades\Actions\RectifyGrade;
use App\Domain\Grades\Actions\ValidateGrades;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Grades\Models\GradeRectification;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Services\DisplayFormats;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Jury : validation, publication et rectification des notes (C9). */
class JuryController extends Controller
{
    /** Une ligne par évaluation notée, puis la note finale de chaque cours. */
    public function index(): Response
    {
        $counts = Grade::selectRaw('course_id, evaluation_id, status, count(*) as total, avg(value) as mean')
            ->groupBy('course_id', 'evaluation_id', 'status')
            ->get()
            ->groupBy(fn (Grade $row) => $row->course_id.'-'.$row->evaluation_id);
        $row = fn (string $key) => [
            'draft' => (int) $counts->get($key)?->firstWhere('status', GradeStatus::Draft)?->total,
            'validated' => (int) $counts->get($key)?->firstWhere('status', GradeStatus::Validated)?->total,
            'published' => (int) $counts->get($key)?->firstWhere('status', GradeStatus::Published)?->total,
        ];

        $courses = Course::whereHas('evaluations', fn ($q) => $q->where('kind', '!=', EvaluationKind::Quiz))
            ->with(['evaluations' => fn ($q) => $q->where('kind', '!=', EvaluationKind::Quiz)
                ->withCount(['attempts as waiting' => fn ($a) => $a->where('status', AttemptStatus::Submitted), 'attempts as composing' => fn ($a) => $a->where('status', AttemptStatus::InProgress)])])
            ->orderBy('title')
            ->get();

        return Inertia::render('manage/Jury', [
            'courses' => $courses->map(fn (Course $course) => [
                ...$course->only('title', 'slug', 'cover'),
                'evaluations' => $course->evaluations->map(fn (Evaluation $e) => [
                    ...$e->only('id', 'title', 'closes_at', 'waiting', 'composing'),
                    ...$row("{$course->id}-{$e->id}"),
                ]),
                'final' => $row("{$course->id}-"),
            ]),
        ]);
    }

    public function show(Course $course, ?Evaluation $evaluation = null): Response
    {
        abort_if($evaluation !== null && $evaluation->course_id !== $course->id, 404);
        $grades = $this->grades($course, $evaluation)->with('user:id,name,registration_number', 'rectifications.author:id,name', 'attempt:id,evaluation_id,anonymous_code')->withCount('appeals')->get();

        return Inertia::render('manage/Grades', [
            'course' => [...$course->only('title', 'slug'), 'pass_mark' => (float) $course->pass_mark],
            'evaluation' => $evaluation?->only('id', 'title'),
            'waiting' => $evaluation?->attempts()->where('status', '!=', AttemptStatus::Graded)->count() ?? 0,
            'grades' => $grades->sortBy('user.name', SORT_NATURAL | SORT_FLAG_CASE)->values()->map(fn (Grade $grade) => [
                ...$grade->only('id', 'value', 'status', 'published_at', 'appeals_count'),
                'learner' => $grade->user->only('name', 'registration_number'),
                'copy' => $grade->attempt?->anonymous_code,
                'rectifications' => $grade->rectifications->map(fn (GradeRectification $r) => [...$r->only('id', 'old_value', 'new_value', 'reason', 'created_at'), 'author' => $r->author->name]),
            ]),
            'flags' => $evaluation === null ? [] : SimilarityFlag::where('evaluation_id', $evaluation->id)
                ->with('attemptA:id,anonymous_code,user_id,evaluation_id', 'attemptA.user:id,name', 'attemptB:id,anonymous_code,user_id,evaluation_id', 'attemptB.user:id,name')
                ->orderByDesc('score')
                ->get()
                ->map(fn (SimilarityFlag $f) => [
                    ...$f->only('id', 'method', 'score', 'details', 'status'),
                    'copies' => [$f->attemptA->user->name, $f->attemptB->user->name],
                ]),
        ]);
    }

    public function validateGrades(Request $request, ValidateGrades $validate, Course $course, ?Evaluation $evaluation = null): RedirectResponse
    {
        $count = $validate($course, $evaluation?->id, $request->user());
        $this->toast(trans_choice('{1} :count note validée.|[2,*] :count notes validées.', max(1, $count)));

        return back();
    }

    public function publish(Request $request, PublishGrades $publish, Course $course, ?Evaluation $evaluation = null): RedirectResponse
    {
        $count = $publish($course, $evaluation?->id, $request->user());
        $this->toast(trans_choice('{1} :count note publiée.|[2,*] :count notes publiées.', max(1, $count)));

        return back();
    }

    /** Rectification d'une note publiée : le motif est obligatoire et reste visible de l'apprenant (§6). */
    public function rectify(Request $request, Grade $grade, RectifyGrade $rectify): RedirectResponse
    {
        abort_unless($grade->isPublished(), 409);
        $data = $request->validate([
            'value' => ['required', 'numeric', 'min:0', 'max:20'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $rectify($grade, round((float) $data['value'], 2), $data['reason'], $request->user());
        $this->toast(__('Note rectifiée. L\'apprenant est prévenu.'));

        return back();
    }

    /** Le jury écarte ou retient un signalement de ressemblance. */
    public function flag(Request $request, SimilarityFlag $flag): RedirectResponse
    {
        abort_if($flag->evaluation === null, 404);
        $flag->update($request->validate(['status' => ['required', 'in:open,dismissed,confirmed']]));
        ActivityLog::record("similarity.{$flag->status}", $flag->evaluation, ['score' => $flag->score]);

        return back();
    }

    /** Procès-verbal au format CSV, lisible par Excel. */
    public function export(Course $course, ?Evaluation $evaluation = null): StreamedResponse
    {
        $grades = $this->grades($course, $evaluation)->with('user:id,name,registration_number')->get()->sortBy('user.name');
        $labels = ['draft' => 'Proposée', 'validated' => 'Validée', 'published' => 'Publiée'];
        $formats = DisplayFormats::of($course->institution);

        return response()->streamDownload(function () use ($grades, $labels, $formats): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Matricule', 'Nom', "Note sur {$formats->scale}", 'État'], ';', '"', '');

            foreach ($grades as $grade) {
                fputcsv($file, [$grade->user->registration_number, $grade->user->name, $formats->score($grade->value), $labels[$grade->status->value]], ';', '"', '');
            }

            fclose($file);
        }, Str::slug($evaluation->title ?? "note finale {$course->title}").'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return Builder<Grade> */
    private function grades(Course $course, ?Evaluation $evaluation): Builder
    {
        return Grade::where('course_id', $course->id)->where('evaluation_id', $evaluation?->id);
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
