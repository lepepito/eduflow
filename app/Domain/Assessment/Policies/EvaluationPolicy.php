<?php

namespace App\Domain\Assessment\Policies;

use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Identity\Enums\Role;
use App\Models\User;

class EvaluationPolicy
{
    /** Préparer le sujet : l'auteur du cours, tant que personne n'a composé. */
    public function update(User $user, Evaluation $evaluation): bool
    {
        return $user->hasRole(Role::Trainer) && $evaluation->course->owner_id === $user->id;
    }

    /** Corriger : les formateurs du cours. Les copies étant anonymes, tous les groupes se partagent la pile. */
    public function grade(User $user, Evaluation $evaluation): bool
    {
        return $user->hasRole(Role::Trainer) && $user->teaches($evaluation->course);
    }
}
