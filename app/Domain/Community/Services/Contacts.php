<?php

namespace App\Domain\Community\Services;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les personnes à qui quelqu'un peut écrire (D5).
 *
 * Un apprenant écrit à ceux qui suivent ou donnent ses cours, un formateur à ses propres groupes et à ses
 * collègues. Tout le monde peut écrire aux responsables, et un responsable à tout l'établissement.
 */
final class Contacts
{
    /** @return Builder<User> */
    public function of(User $user): Builder
    {
        $query = User::query()
            ->whereKeyNot($user->id)
            ->where('institution_id', $user->institution_id)
            ->whereNotNull('institution_id')
            ->where('is_active', true);

        if ($user->hasRole(Role::Manager)) {
            return $query;
        }

        $followed = Enrollment::active()->where('user_id', $user->id)->pluck('course_id');
        $taught = $user->hasRole(Role::Trainer) ? Course::taughtBy($user)->pluck('id') : collect();
        $courses = $followed->merge($taught)->unique()->values();

        return $query->where(fn (Builder $q) => $q
            ->whereHas('roles', fn (Builder $r) => $r->where('name', Role::Manager->value))
            ->orWhereIn('id', Enrollment::active()->whereIn('course_id', $followed)->select('user_id'))
            ->orWhereIn('id', Enrollment::active()->visibleTo($user)->select('user_id'))
            ->orWhereIn('id', Course::whereIn('id', $courses)->select('owner_id'))
            ->orWhereIn('id', fn ($g) => $g->from('groups')->whereIn('course_id', $courses)->select('trainer_id')));
    }

    public function canWrite(User $from, User $to): bool
    {
        return $this->of($from)->whereKey($to->id)->exists();
    }
}
