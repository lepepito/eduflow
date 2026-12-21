<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\VersionStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\CourseVersion;
use Illuminate\Support\Facades\DB;

/**
 * Ouvre un brouillon à partir de la version publiée. Modules et leçons sont copiés
 * avec la même clé, donc la progression et les prérequis restent valables (A1).
 */
final class StartNewVersion
{
    public function __invoke(Course $course): CourseVersion
    {
        if ($draft = $course->draftVersion()->first()) {
            return $draft;
        }

        return DB::transaction(function () use ($course): CourseVersion {
            $draft = $course->versions()->create([
                'number' => (int) $course->versions()->max('number') + 1,
                'status' => VersionStatus::Draft,
            ]);

            foreach ($course->currentVersion->modules()->with('lessons')->get() as $module) {
                $copy = $module->replicate(['course_version_id']);
                $draft->modules()->save($copy);

                foreach ($module->lessons as $lesson) {
                    $copy->lessons()->save($lesson->replicate(['module_id']));
                }
            }

            return $draft;
        });
    }
}
