<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\CourseVersion;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Catalog\Models\Module;
use App\Domain\Learning\Rules\InvalidRule;
use App\Domain\Learning\Rules\LessonCompleted;
use App\Domain\Learning\Rules\RuleParser;
use App\Domain\Learning\Rules\ScoreAtLeast;

/**
 * Contrôles faits avant de publier une version : aucune règle ne doit viser un
 * contenu absent, et les prérequis ne doivent pas tourner en rond (§10).
 */
final class PublicationCheck
{
    /** @return list<string> Problèmes trouvés, dans l'ordre du cours. Vide si tout va bien. */
    public function problems(CourseVersion $version): array
    {
        $version->loadMissing('modules.lessons', 'course');
        $lessons = $version->modules->flatMap->lessons;

        if ($lessons->isEmpty()) {
            return [__('Le cours ne contient encore aucune leçon.')];
        }

        $titles = $lessons->pluck('title', 'key')->all();
        $evaluationIds = $version->course->evaluations()->pluck('id')->all();
        // Réussir un quiz suppose d'avoir ouvert la leçon qui le contient.
        $lessonOfQuiz = $lessons->whereNotNull('evaluation_id')->pluck('key', 'evaluation_id')->all();

        $problems = [];
        $graph = [];

        foreach ($version->modules as $module) {
            foreach ($module->lessons as $lesson) {
                [$dependencies, $errors] = $this->dependencies($module, $lesson, $titles, $evaluationIds, $lessonOfQuiz);
                $graph[$lesson->key] = $dependencies;
                array_push($problems, ...$errors);

                if ($lesson->type->value === 'quiz' && $lesson->evaluation_id === null) {
                    $problems[] = __('« :lesson » est un quiz sans évaluation rattachée.', ['lesson' => $lesson->title]);
                }

                if ($lesson->type->value === 'video' && $lesson->media_id === null) {
                    $problems[] = __('« :lesson » est une leçon vidéo sans vidéo.', ['lesson' => $lesson->title]);
                }
            }
        }

        if ($cycle = $this->findCycle($graph)) {
            $path = implode(', ', array_map(fn (string $key) => "« {$titles[$key]} »", $cycle));
            $problems[] = __('Prérequis qui tournent en rond : :path.', ['path' => $path]);
        }

        return array_values(array_unique($problems));
    }

    /**
     * @param  array<string, string>  $titles
     * @param  list<int>  $evaluationIds
     * @param  array<int, string>  $lessonOfQuiz
     * @return array{0: list<string>, 1: list<string>}
     */
    private function dependencies(Module $module, Lesson $lesson, array $titles, array $evaluationIds, array $lessonOfQuiz): array
    {
        $dependencies = [];
        $errors = [];

        foreach ([$module->unlock_rule, $lesson->unlock_rule] as $rule) {
            try {
                $leaves = RuleParser::parse($rule)->leaves();
            } catch (InvalidRule) {
                $errors[] = __('« :lesson » : règle illisible. Refaites-la.', ['lesson' => $lesson->title]);

                continue;
            }

            foreach ($leaves as $leaf) {
                if ($leaf instanceof LessonCompleted) {
                    isset($titles[$leaf->lessonKey])
                        ? $dependencies[] = $leaf->lessonKey
                        : $errors[] = __('« :lesson » dépend d\'une leçon qui n\'existe plus dans cette version.', ['lesson' => $lesson->title]);
                }

                if ($leaf instanceof ScoreAtLeast) {
                    if (! in_array($leaf->evaluationId, $evaluationIds, true)) {
                        $errors[] = __('« :lesson » dépend d\'une évaluation qui n\'existe plus.', ['lesson' => $lesson->title]);
                    } elseif (isset($lessonOfQuiz[$leaf->evaluationId])) {
                        $dependencies[] = $lessonOfQuiz[$leaf->evaluationId];
                    }
                }
            }
        }

        return [array_values(array_unique($dependencies)), $errors];
    }

    /**
     * Parcours en profondeur : un nœud retrouvé dans la pile en cours ferme un cycle.
     *
     * @param  array<string, list<string>>  $graph
     * @return list<string>|null
     */
    private function findCycle(array $graph): ?array
    {
        $done = [];

        $visit = function (string $node, array $stack) use (&$visit, &$done, $graph): ?array {
            if (($start = array_search($node, $stack, true)) !== false) {
                return [...array_slice($stack, $start), $node];
            }

            if (isset($done[$node])) {
                return null;
            }

            foreach ($graph[$node] ?? [] as $next) {
                if ($cycle = $visit($next, [...$stack, $node])) {
                    return $cycle;
                }
            }

            $done[$node] = true;

            return null;
        };

        foreach (array_keys($graph) as $node) {
            if ($cycle = $visit($node, [])) {
                return $cycle;
            }
        }

        return null;
    }
}
