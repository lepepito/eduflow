<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Exceptions\NotEnoughQuestions;
use App\Domain\Assessment\Jobs\AnalyzeEvaluation;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\AttemptQuestion;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Assessment\Models\SimilarityFlag;
use App\Domain\Assessment\Services\CopyPresenter;
use App\Domain\Assessment\Services\QuestionDrawer;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Models\ActivityLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Préparation des évaluations d'un cours : règles de tirage, conditions et réglages (C2, C3, C5). */
class EvaluationController extends Controller
{
    public function index(Course $course): Response
    {
        return Inertia::render('teach/Evaluations', [
            'course' => CourseController::header($course),
            'evaluations' => $course->evaluations()
                ->withCount(['attempts as submitted' => fn ($q) => $q->where('status', '!=', AttemptStatus::InProgress), 'attempts as graded' => fn ($q) => $q->where('status', AttemptStatus::Graded)])
                ->orderByRaw("case kind when 'exam' then 0 when 'assignment' then 1 else 2 end")
                ->orderBy('title')
                ->get()
                ->map(fn (Evaluation $e) => [
                    ...$e->only('id', 'title', 'kind', 'status', 'opens_at', 'closes_at', 'duration_min', 'submitted', 'graded'),
                    'questions' => $e->questionCount(),
                    'mean' => $e->stats['mean'] ?? null,
                ]),
        ]);
    }

    public function create(Request $request, Course $course): Response
    {
        $kind = EvaluationKind::tryFrom((string) $request->query('kind')) ?? EvaluationKind::Quiz;

        return $this->form($request, $course, new Evaluation([
            'course_id' => $course->id,
            'kind' => $kind,
            'title' => '',
            'draw_rules' => [],
            'duration_min' => $kind === EvaluationKind::Exam ? 60 : null,
            'secure_mode' => $kind === EvaluationKind::Exam,
            'max_attempts' => $kind === EvaluationKind::Quiz ? null : 1,
        ]));
    }

    public function edit(Request $request, Course $course, Evaluation $evaluation): Response
    {
        return $this->form($request, $course, $evaluation);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $evaluation = $course->evaluations()->create([...$this->validated($request, $course), 'created_by' => $request->user()->id]);
        ActivityLog::record('evaluation.created', $evaluation, ['title' => $evaluation->title]);

        return redirect()->route('teach.evaluations.edit', [$course, $evaluation]);
    }

    public function update(Request $request, Course $course, Evaluation $evaluation): RedirectResponse
    {
        // Un sujet déjà distribué est figé : tous les candidats composent sous les mêmes règles.
        if ($evaluation->attempts()->exists()) {
            throw ValidationException::withMessages(['title' => __('Des candidats ont déjà composé : cette évaluation ne se modifie plus.')]);
        }

        $evaluation->update($this->validated($request, $course, $evaluation));
        ActivityLog::record('evaluation.updated', $evaluation, ['changed' => array_keys($evaluation->getChanges())]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Évaluation enregistrée.')]);

        return back();
    }

    public function destroy(Course $course, Evaluation $evaluation): RedirectResponse
    {
        abort_if($evaluation->attempts()->exists(), 409);
        $evaluation->delete();

        return redirect()->route('teach.evaluations.index', $course);
    }

    /** Exemple de sujet tel qu'un candidat le recevrait, avec une graine au hasard. */
    public function preview(Course $course, Evaluation $evaluation, QuestionDrawer $drawer, CopyPresenter $copy): JsonResponse
    {
        try {
            $drawn = $drawer->draw($evaluation, random_int(1, PHP_INT_MAX));
        } catch (NotEnoughQuestions $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(array_map(fn (array $item, int $i) => $copy->question(
            (new AttemptQuestion(['position' => $i + 1, 'points' => $item['question']->points, 'option_order' => $item['option_order']]))
                ->setRelation('question', $item['question']),
        ), $drawn, array_keys($drawn)));
    }

    /** Résultats et statistiques d'une évaluation (C8, E4). */
    public function results(Course $course, Evaluation $evaluation): Response
    {
        $stats = $evaluation->stats;
        $questions = Question::findMany(array_column($stats['items'] ?? [], 'question_id'))->keyBy('id');

        return Inertia::render('teach/Results', [
            'course' => CourseController::header($course),
            'evaluation' => [...$evaluation->only('id', 'title', 'kind'), 'pass_score' => (float) $evaluation->pass_score],
            'stats' => $stats === null ? null : [
                ...$stats,
                'items' => array_map(fn (array $item) => [
                    ...$item,
                    'theme' => $questions->get($item['question_id'])?->theme,
                    'statement' => $questions->get($item['question_id'])?->statement,
                    'type' => $questions->get($item['question_id'])?->type->label(),
                ], $stats['items']),
            ],
            'waiting' => $evaluation->attempts()->where('status', AttemptStatus::Submitted)->count(),
            'flags' => SimilarityFlag::where('evaluation_id', $evaluation->id)
                ->with('attemptA:id,anonymous_code,evaluation_id', 'attemptB:id,anonymous_code,evaluation_id')
                ->orderByDesc('score')
                ->limit(20)
                ->get()
                ->map(fn (SimilarityFlag $flag) => [
                    ...$flag->only('id', 'method', 'score', 'details', 'status'),
                    'copies' => [$flag->attemptA->anonymous_code, $flag->attemptB->anonymous_code],
                ]),
            'attempts' => $evaluation->kind === EvaluationKind::Quiz ? $evaluation->attempts()->with('user:id,name')->latest('id')->limit(50)->get()
                ->map(fn (Attempt $a) => [...$a->only('id', 'number', 'score', 'status', 'submitted_at'), 'learner' => $a->user->name]) : [],
        ]);
    }

    public function analyze(Course $course, Evaluation $evaluation): RedirectResponse
    {
        AnalyzeEvaluation::dispatchSync($evaluation);

        return back();
    }

    private function form(Request $request, Course $course, Evaluation $evaluation): Response
    {
        $banks = QuestionBank::where(fn ($q) => $q->where('owner_id', $request->user()->id)->orWhere('course_id', $course->id))->orderBy('title')->get();
        // Nombre de questions par banque, thème et difficulté : le formulaire dit aussitôt si un tirage est possible.
        $stock = Question::whereIn('bank_id', $banks->pluck('id'))
            ->where('is_active', true)
            ->selectRaw('bank_id, theme, difficulty, count(*) as total, avg(points) as points')
            ->groupBy('bank_id', 'theme', 'difficulty')
            ->get();
        $version = $course->draftVersion ?? $course->currentVersion;

        return Inertia::render('teach/EvaluationForm', [
            'course' => CourseController::header($course),
            'evaluation' => [
                ...$evaluation->only('id', 'title', 'kind', 'instructions', 'status', 'opens_at', 'closes_at', 'duration_min', 'draw_rules', 'access_rule',
                    'shuffle_questions', 'shuffle_options', 'secure_mode', 'max_attempts', 'double_marking'),
                'pass_score' => (float) $evaluation->pass_score,
                'marking_gap' => (float) $evaluation->marking_gap,
                'is_locked' => $evaluation->exists && $evaluation->attempts()->exists(),
            ],
            'banks' => $banks->map(fn (QuestionBank $bank) => [
                ...$bank->only('id', 'title'),
                'stock' => $stock->where('bank_id', $bank->id)->values()->map(fn ($s) => [
                    'theme' => $s->theme, 'difficulty' => $s->difficulty, 'total' => (int) $s->total, 'points' => (float) $s->points,
                ]),
            ]),
            'references' => ContentController::references($course, $version->load('modules.lessons')),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Course $course, ?Evaluation $evaluation = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::enum(EvaluationKind::class)],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(EvaluationStatus::class)],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after:opens_at'],
            'duration_min' => ['nullable', 'required_if:kind,exam', 'integer', 'min:1', 'max:600'],
            'draw_rules' => ['present', 'array', 'max:30', Rule::requiredIf($request->input('status') === EvaluationStatus::Ready->value)],
            'draw_rules.*.bank_id' => ['required', Rule::exists('question_banks', 'id')->where('institution_id', $course->institution_id)],
            'draw_rules.*.theme' => ['nullable', 'string', 'max:100'],
            'draw_rules.*.difficulty' => ['nullable', 'integer', 'between:1,3'],
            'draw_rules.*.count' => ['required', 'integer', 'min:1', 'max:100'],
            'access_rule' => ['nullable', 'array', ContentController::validRule(...)],
            'shuffle_questions' => ['required', 'boolean'],
            'shuffle_options' => ['required', 'boolean'],
            'secure_mode' => ['required', 'boolean'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:100'],
            'pass_score' => ['required', 'numeric', 'min:0', 'max:20'],
            'double_marking' => ['required', 'boolean'],
            'marking_gap' => ['required', 'numeric', 'min:0.5', 'max:20'],
        ]);

        // Les dates d'un examen sont fixées par le responsable, avec les salles et les surveillants.
        $isExam = $data['kind'] === EvaluationKind::Exam->value;
        $dates = $isExam
            ? ['opens_at' => $evaluation?->opens_at, 'closes_at' => $evaluation?->closes_at, 'max_attempts' => 1]
            : array_map(fn (?string $date) => $date === null ? null : Carbon::parse($date)->utc(), ['opens_at' => $data['opens_at'] ?? null, 'closes_at' => $data['closes_at'] ?? null]);

        $this->assertDrawable($course, $data['draw_rules']);

        return [...$data, ...$dates];
    }

    /**
     * Le tirage doit être possible : on l'essaie avant d'enregistrer, plutôt que le jour de l'examen.
     *
     * @param  list<array<string, mixed>>  $rules
     */
    private function assertDrawable(Course $course, array $rules): void
    {
        try {
            app(QuestionDrawer::class)->draw(new Evaluation(['course_id' => $course->id, 'draw_rules' => $rules, 'title' => '']), 1);
        } catch (NotEnoughQuestions $e) {
            throw ValidationException::withMessages(['draw_rules' => $e->getMessage()]);
        }
    }
}
