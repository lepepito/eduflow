<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\VersionStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Crée un cours avec sa première version en brouillon. */
final class CreateCourse
{
    /** @param array<string, mixed> $attributes */
    public function __invoke(User $owner, array $attributes): Course
    {
        return DB::transaction(function () use ($owner, $attributes): Course {
            $course = Course::create([
                'institution_id' => $owner->institution_id,
                'owner_id' => $owner->id,
                'slug' => $this->uniqueSlug($attributes['title']),
                ...$attributes,
            ]);

            $course->versions()->create(['number' => 1, 'status' => VersionStatus::Draft]);
            ActivityLog::record('course.created', $course, ['title' => $course->title], $owner);

            return $course;
        });
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'cours';
        $slug = $base;

        for ($i = 2; Course::withoutGlobalScopes()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
