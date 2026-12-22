<?php

namespace App\Domain\Community\Models;

use App\Domain\Catalog\Models\Course;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitutionThroughCourse;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fil du forum d'un cours (D4).
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property int|null $solution_post_id
 */
#[Unguarded]
class ForumThread extends Model
{
    use BelongsToInstitutionThroughCourse;

    protected function casts(): array
    {
        return ['is_pinned' => 'boolean', 'is_locked' => 'boolean', 'last_post_at' => 'datetime'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ForumPost, $this> */
    public function solution(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'solution_post_id');
    }

    /** @return HasMany<ForumPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(ForumPost::class, 'thread_id');
    }
}
