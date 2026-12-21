<?php

namespace Database\Factories;

use App\Domain\Identity\Models\Institution;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Institution> */
class InstitutionFactory extends Factory
{
    protected $model = Institution::class;

    public function definition(): array
    {
        $city = fake()->unique()->city();

        return ['name' => "Institut {$city}", 'slug' => Str::slug("institut {$city}"), 'city' => $city];
    }
}
