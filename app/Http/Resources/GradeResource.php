<?php

namespace App\Http\Resources;

use App\Domain\Grades\Models\Grade;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Grade */
class GradeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course' => $this->course->only('slug', 'title', 'code'),
            // Sans évaluation, c'est la note finale du cours.
            'evaluation' => $this->evaluation?->only('id', 'title'),
            'value' => (float) $this->value,
            'published_at' => $this->published_at,
            'rectifications' => $this->rectifications->map(fn ($r) => [
                'old_value' => (float) $r->old_value,
                'new_value' => (float) $r->new_value,
                'reason' => $r->reason,
                'at' => $r->created_at,
            ]),
        ];
    }
}
