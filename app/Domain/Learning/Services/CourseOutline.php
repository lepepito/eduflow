<?php

namespace App\Domain\Learning\Services;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\CourseVersion;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Catalog\Models\Module;
use App\Domain\Learning\Models\LessonProgress;
use App\Domain\Learning\Rules\AllOf;
use App\Domain\Learning\Rules\LearnerFacts;
use App\Domain\Learning\Rules\RuleLabels;
use App\Domain\Learning\Rules\RuleParser;
use App\Models\User;
use Illuminate\Support\Collection;

/** Le sommaire d'un cours vu par un apprenant : ce qui est fait, ouvert ou verrouillé, et pourquoi. */
final class CourseOutline
{
    /** @var Collection<string, LessonProgress> */
    private Collection $progress;

    private RuleLabels $labels;

    private LearnerFacts $facts;

    public function __construct(
        private readonly Course $course,
        private readonly CourseVersion $version,
        User $user,
    ) {
        $version->loadMissing('modules.lessons');

        $this->facts = new DatabaseLearnerFacts($user);
        $this->labels = self::labelsFor($course, $version);
        $this->progress = LessonProgress::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->get()
            ->keyBy('lesson_key');
    }

    public static function labelsFor(Course $course, CourseVersion $version): RuleLabels
    {
        return new RuleLabels(
            $version->modules->flatMap->lessons->pluck('title', 'key')->all(),
            $course->evaluations()->pluck('title', 'id')->all(),
        );
    }

    /** Une leçon s'ouvre quand sa règle ET celle de son module sont satisfaites. */
    public function isUnlocked(Lesson $lesson): bool
    {
        return $this->condition($lesson)->isSatisfiedBy($this->facts);
    }

    /** @return array<string, mixed> */
    public function explainLock(Lesson $lesson): array
    {
        return $this->condition($lesson)->explain($this->facts, $this->labels);
    }

    public function isCompleted(Lesson $lesson): bool
    {
        return $this->progressOf($lesson)?->completed_at !== null;
    }

    public function progressOf(Lesson $lesson): ?LessonProgress
    {
        return $this->progress->get($lesson->key);
    }

    /** @return list<array<string, mixed>> */
    public function modules(): array
    {
        return $this->version->modules->map(fn (Module $module) => [
            'key' => $module->key,
            'title' => $module->title,
            'lessons' => $module->lessons->map(function (Lesson $lesson) {
                $unlocked = $this->isUnlocked($lesson);

                return [
                    'key' => $lesson->key,
                    'title' => $lesson->title,
                    'type' => $lesson->type,
                    'duration_min' => $lesson->duration_min,
                    'is_required' => $lesson->is_required,
                    'completed' => $this->isCompleted($lesson),
                    'started' => $this->progressOf($lesson) !== null,
                    'unlocked' => $unlocked,
                    'lock' => $unlocked ? null : $this->explainLock($lesson),
                ];
            })->all(),
        ])->all();
    }

    /** Leçon à ouvrir quand l'apprenant clique sur « Reprendre ». */
    public function nextLesson(): ?Lesson
    {
        $lessons = $this->version->modules->flatMap->lessons;

        return $lessons->first(fn (Lesson $l) => ! $this->isCompleted($l) && $this->isUnlocked($l))
            ?? $lessons->first();
    }

    /** Part des leçons obligatoires terminées, de 0 à 100. */
    public function percent(): int
    {
        $required = $this->version->modules->flatMap->lessons->where('is_required', true);

        if ($required->isEmpty()) {
            return 0;
        }

        $done = $required->filter(fn (Lesson $l) => $this->isCompleted($l))->count();

        return (int) floor($done / $required->count() * 100);
    }

    private function condition(Lesson $lesson): AllOf
    {
        return new AllOf(array_values(array_filter([
            $lesson->module->unlock_rule ? RuleParser::parse($lesson->module->unlock_rule) : null,
            $lesson->unlock_rule ? RuleParser::parse($lesson->unlock_rule) : null,
        ])));
    }
}
