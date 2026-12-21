<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\AttemptQuestion;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Catalog\Models\Course;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveQuestionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Banques de questions : thèmes, difficulté, poids de tirage et statistiques (C1). */
class QuestionBankController extends Controller
{
    public function index(Request $request): Response
    {
        $courses = Course::taughtBy($request->user())->orderBy('title')->get(['id', 'title', 'cover', 'institution_id']);

        return Inertia::render('teach/Banks', [
            'banks' => QuestionBank::where(fn ($q) => $q->where('owner_id', $request->user()->id)->orWhereIn('course_id', $courses->pluck('id')))
                ->with('course:id,title,cover')
                ->withCount(['questions' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('title')
                ->get()
                ->map(fn (QuestionBank $bank) => [
                    ...$bank->only('id', 'title', 'questions_count'),
                    'course' => $bank->course?->only('title', 'cover'),
                ]),
            'courses' => $courses->map->only('id', 'title'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'course_id' => ['nullable', Rule::in(Course::taughtBy($request->user())->pluck('id'))],
        ]);

        return redirect()->route('teach.banks.show', QuestionBank::create([...$data, 'owner_id' => $request->user()->id]));
    }

    public function show(QuestionBank $bank): Response
    {
        return Inertia::render('teach/Bank', [
            'bank' => [...$bank->only('id', 'title'), 'course' => $bank->course?->title],
            'questions' => $bank->questions()->where('is_active', true)->orderBy('theme')->orderBy('id')->get()
                ->map(fn (Question $question) => [
                    ...$question->only('id', 'type', 'theme', 'difficulty', 'points', 'weight', 'statement', 'options', 'solution', 'rubric', 'explanation', 'stats'),
                    'type_label' => $question->type->label(),
                ]),
            'types' => array_map(fn (QuestionType $t) => ['value' => $t->value, 'label' => $t->label(), 'is_manual' => ! $t->isAutoGraded()], QuestionType::cases()),
        ]);
    }

    public function storeQuestion(SaveQuestionRequest $request, QuestionBank $bank): RedirectResponse
    {
        $bank->questions()->create($request->question());

        return back();
    }

    /**
     * Une question déjà posée ne change plus : les copies passées doivent rester lisibles telles qu'elles
     * ont été composées. La modifier en crée une nouvelle et retire l'ancienne des prochains tirages.
     */
    public function updateQuestion(SaveQuestionRequest $request, QuestionBank $bank, Question $question): RedirectResponse
    {
        abort_unless($question->bank_id === $bank->id, 404);

        if ($this->wasDrawn($question)) {
            $question->update(['is_active' => false]);
            $bank->questions()->create($request->question());
        } else {
            $question->update($request->question());
        }

        return back();
    }

    public function destroyQuestion(QuestionBank $bank, Question $question): RedirectResponse
    {
        abort_unless($question->bank_id === $bank->id, 404);
        $this->wasDrawn($question) ? $question->update(['is_active' => false]) : $question->delete();

        return back();
    }

    private function wasDrawn(Question $question): bool
    {
        return AttemptQuestion::where('question_id', $question->id)->exists();
    }
}
