<?php

namespace App\Domain\Learning\Models;

use App\Domain\Catalog\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Progression d'un apprenant sur une leçon, rattachée à la clé stable de la leçon (A4).
 *
 * @property int $user_id
 * @property string $lesson_key
 * @property string $status
 * @property int $time_spent_s
 * @property float $video_position_s
 */
#[Unguarded]
class LessonProgress extends Model
{
    protected $table = 'lesson_progress';

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'video_position_s' => 'float'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
