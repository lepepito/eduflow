<?php

namespace App\Http\Resources;

use App\Domain\Catalog\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Enrollment */
class EnrollmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'course' => new CourseResource($this->whenLoaded('course')),
            'learner' => $this->whenLoaded('user', fn () => $this->user->only('id', 'name', 'email', 'registration_number')),
            'group' => $this->whenLoaded('group', fn () => $this->group?->only('id', 'name')),
            'status' => $this->status,
            'progress_percent' => $this->progress_percent,
            'waitlist_position' => $this->waitlist_position,
            'last_activity_at' => $this->last_activity_at,
            'completed_at' => $this->completed_at,
            'ends_at' => $this->ends_at,
        ];
    }
}
