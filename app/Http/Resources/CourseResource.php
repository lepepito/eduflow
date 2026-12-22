<?php

namespace App\Http\Resources;

use App\Domain\Catalog\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Course */
class CourseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'code' => $this->code,
            'title' => $this->title,
            'summary' => $this->summary,
            'subject' => $this->subject,
            'hours' => $this->hours,
            'price_cents' => $this->price_cents,
            'currency' => 'MAD',
            'trainer' => $this->whenLoaded('owner', fn () => $this->owner->name),
            'institution' => $this->whenLoaded('institution', fn () => $this->institution->name),
            'seats_left' => $this->when($request->routeIs('api.courses.show'), fn () => $this->seatsLeft()),
            'modules' => $this->whenLoaded('currentVersion', fn () => $this->currentVersion?->modules->map(fn ($module) => [
                'title' => $module->title,
                'lessons' => $module->lessons->map->only('title', 'type', 'duration_min'),
            ])),
        ];
    }
}
