<?php

namespace App\Domain\Assessment\Policies;

use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Identity\Enums\Role;
use App\Models\User;

class ExamRoomPolicy
{
    /** Suivre une salle : son surveillant, ou un responsable de l'établissement. */
    public function proctor(User $user, ExamRoom $room): bool
    {
        return $room->proctor_id === $user->id
            // La relation passe par la portée d'établissement : vide pour une salle d'ailleurs.
            || ($user->hasRole(Role::Manager) && $room->evaluation !== null);
    }
}
