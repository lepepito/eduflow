<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\VersionStatus;
use App\Domain\Catalog\Models\CourseVersion;
use App\Domain\Catalog\Services\PublicationCheck;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Learning\Actions\RefreshCourseProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fige le brouillon et en fait la version suivie par les apprenants.
 * Leur progression est conservée : elle pointe la clé stable des leçons.
 */
final class PublishVersion
{
    public function __construct(
        private readonly PublicationCheck $check,
        private readonly RefreshCourseProgress $refreshProgress,
    ) {}

    public function __invoke(CourseVersion $version): CourseVersion
    {
        if ($problems = $this->check->problems($version)) {
            throw ValidationException::withMessages(['version' => $problems]);
        }

        DB::transaction(function () use ($version): void {
            $course = $version->course;

            $course->versions()
                ->where('status', VersionStatus::Published)
                ->update(['status' => VersionStatus::Archived]);

            $version->update(['status' => VersionStatus::Published, 'published_at' => now()]);
            $course->update(['current_version_id' => $version->id]);

            ActivityLog::record('course.published', $course, ['version' => $version->number]);
        });

        // Les leçons ont pu changer : on recalcule l'avancement de chaque inscrit.
        ($this->refreshProgress)($version->course->refresh());

        return $version;
    }
}
