<?php

namespace App\Domain\Catalog\Policies;

use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Enums\Role;
use App\Models\User;

/** Le cloisonnement par établissement est déjà fait par la portée globale du modèle. */
class CoursePolicy
{
    /** Voir l'espace formateur du cours : son auteur, et les formateurs qui y animent un groupe. */
    public function teach(User $user, Course $course): bool
    {
        return $user->hasRole(Role::Trainer) && $user->teaches($course);
    }

    /** Modifier le contenu et les réglages : son auteur seulement. */
    public function update(User $user, Course $course): bool
    {
        return $user->hasRole(Role::Trainer) && $course->owner_id === $user->id;
    }

    /** Modérer le forum : les formateurs du cours et le responsable de l'établissement. */
    public function moderate(User $user, Course $course): bool
    {
        return $user->hasRole(Role::Manager) || $this->teach($user, $course);
    }

    /** Lire le forum et y écrire. */
    public function discuss(User $user, Course $course): bool
    {
        return $user->isEnrolledIn($course) || $this->moderate($user, $course);
    }
}
