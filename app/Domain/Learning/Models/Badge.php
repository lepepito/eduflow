<?php

namespace App\Domain\Learning\Models;

use App\Domain\Catalog\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Badge d'un cours, réglé par son formateur (E3).
 *
 * @property int $id
 * @property string $title
 * @property string $criterion
 * @property int $threshold
 * @property string $icon
 * @property string $tone
 */
#[Unguarded]
class Badge extends Model
{
    public const CRITERIA = ['points', 'lesson', 'quiz', 'solution', 'live'];

    public const ICONS = ['star', 'book', 'check', 'trophy', 'flame', 'handshake', 'calendar', 'lightbulb'];

    public const TONES = ['blue', 'green', 'red', 'amber'];

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function holders(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('awarded_at');
    }
}
