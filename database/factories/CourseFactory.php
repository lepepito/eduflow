<?php

namespace Database\Factories;

use App\Domain\Catalog\Enums\VersionStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Course> */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    public function definition(): array
    {
        $title = Str::ucfirst(fake()->unique()->words(3, true));

        return [
            'institution_id' => Institution::factory(),
            'owner_id' => fn (array $attributes) => User::factory()
                ->role(Role::Trainer)
                ->create(['institution_id' => $attributes['institution_id']]),
            'title' => $title,
            'slug' => Str::slug($title),
            'code' => Str::upper(fake()->bothify('??-###')),
            'cover' => 'bleu',
            'hours' => 20,
        ];
    }

    /** Un cours publié, avec un module et le nombre de leçons demandé. */
    public function published(int $lessons = 3): static
    {
        return $this->afterCreating(function (Course $course) use ($lessons): void {
            $version = $course->versions()->create([
                'number' => 1,
                'status' => VersionStatus::Published,
                'published_at' => now(),
            ]);
            $module = $version->modules()->create(['title' => 'Module 1', 'position' => 1]);

            for ($i = 1; $i <= $lessons; $i++) {
                $module->lessons()->create(['title' => "Leçon {$i}", 'position' => $i]);
            }

            $course->update(['current_version_id' => $version->id]);
        });
    }
}
