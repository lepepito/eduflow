<?php

namespace App\Domain\Community\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Group;
use App\Domain\Catalog\Models\Program;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Annonce ciblée : établissement, cursus, cours ou groupe (D5).
 *
 * @property string $title
 * @property string $body
 */
#[Unguarded]
class Announcement extends Model
{
    use BelongsToInstitution;

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<Program, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
