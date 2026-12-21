<?php

namespace App\Domain\Grades\Models;

use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Models\Course;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un terme de la formule pondérée de la note finale (§6).
 *
 * @property int $course_id
 * @property int|null $evaluation_id
 * @property string $kind
 * @property string $label
 * @property float $weight
 */
#[Unguarded]
class GradingComponent extends Model
{
    protected function casts(): array
    {
        return ['weight' => 'float'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }
}
