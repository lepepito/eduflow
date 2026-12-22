<?php

use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Catalog\Models\Course;
use App\Domain\Learning\Services\Remediation;

beforeEach(function () {
    $this->freezeSecond();
    $this->course = Course::factory()->published()->create();
    [$this->joins, $this->groups, $this->other] = $this->course->currentVersion->lessons()->get()->all();
    $this->joins->update(['themes' => ['Jointures']]);
    $this->groups->update(['themes' => ['Agrégats', 'Jointures']]);
    $this->learner = enrolled($this->course);
    $bank = QuestionBank::factory()->create(['course_id' => $this->course->id]);

    foreach (['Jointures', 'Agrégats', 'Sans leçon'] as $theme) {
        Question::factory()->count(4)->create(['bank_id' => $bank->id, 'theme' => $theme]);
    }

    $this->quiz = Evaluation::factory()->create([
        'course_id' => $this->course->id,
        'kind' => 'quiz',
        'max_attempts' => null,
        'draw_rules' => array_map(fn (string $theme) => ['bank_id' => $bank->id, 'theme' => $theme, 'difficulty' => null, 'count' => 4], ['Jointures', 'Agrégats', 'Sans leçon']),
    ]);
    /** Passe le quiz avec, par thème, le nombre de bonnes réponses demandé. */
    $this->take = function (array $right): Attempt {
        $attempt = startedAttempt($this->quiz, $this->learner);
        $rank = [];
        $answers = $attempt->questions()->with('question')->get()->map(function ($item) use ($right, &$rank): array {
            $theme = $item->question->theme;
            $rank[$theme] = ($rank[$theme] ?? 0) + 1;
            $good = $item->question->solution['choice'];

            return ['question_id' => $item->question_id, 'value' => ['choice' => $rank[$theme] <= $right[$theme] ? $good : ($good === 'a' ? 'b' : 'a')], 'seq' => 1];
        })->all();
        app(SaveAnswers::class)($attempt->id, $answers);

        return app(SubmitAttempt::class)($attempt);
    };
});

it('renvoie vers les leçons des thèmes ratés, du plus faible au moins faible', function () {
    $attempt = ($this->take)(['Jointures' => 2, 'Agrégats' => 0, 'Sans leçon' => 0]);

    expect(app(Remediation::class)->after($attempt)->all())->toBe([
        ['theme' => 'Agrégats', 'percent' => 0, 'lessons' => [['key' => $this->groups->key, 'title' => $this->groups->title]]],
        ['theme' => 'Jointures', 'percent' => 50, 'lessons' => [
            ['key' => $this->joins->key, 'title' => $this->joins->title],
            ['key' => $this->groups->key, 'title' => $this->groups->title],
        ]],
    ]);
});

it('ne conseille rien sur un thème réussi', function () {
    expect(app(Remediation::class)->after(($this->take)(['Jointures' => 3, 'Agrégats' => 4, 'Sans leçon' => 4]))->all())->toBe([]);
});

it('suit les progrès : la dernière copie fait foi', function () {
    ($this->take)(['Jointures' => 0, 'Agrégats' => 0, 'Sans leçon' => 0]);
    $this->travel(1)->hours();
    ($this->take)(['Jointures' => 4, 'Agrégats' => 1, 'Sans leçon' => 0]);

    expect(app(Remediation::class)->in($this->course, $this->learner)->pluck('percent', 'theme')->all())->toBe(['Agrégats' => 25]);
});

it('ne dit rien d\'un examen dont la note n\'est pas publiée', function () {
    $this->quiz->update(['kind' => 'exam', 'opens_at' => now()->subHour(), 'closes_at' => now()->addHours(3)]);
    $attempt = ($this->take)(['Jointures' => 0, 'Agrégats' => 0, 'Sans leçon' => 0]);

    expect(app(Remediation::class)->in($this->course, $this->learner)->all())->toBe([]);
    $this->actingAs($this->learner)->get(route('learn.attempts.show', $attempt))->assertInertia(fn ($page) => $page->where('advice', []));
});
