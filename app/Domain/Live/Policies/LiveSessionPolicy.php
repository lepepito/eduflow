<?php

namespace App\Domain\Live\Policies;

use App\Domain\Identity\Enums\Role;
use App\Domain\Live\Models\LiveSession;
use App\Models\User;

class LiveSessionPolicy
{
    /** Entrer en classe : le formateur qui l'anime, ses collègues du cours, et les apprenants attendus. */
    public function join(User $user, LiveSession $session): bool
    {
        if ($session->course === null) {
            return false;
        }

        return $this->host($user, $session)
            || ($user->hasRole(Role::Trainer) && $user->teaches($session->course))
            || $session->expected()->whereKey($user->id)->exists();
    }

    /** Animer : ouvrir, fermer, former les sous-groupes, effacer le tableau. */
    public function host(User $user, LiveSession $session): bool
    {
        return $session->host_id === $user->id && $user->hasRole(Role::Trainer);
    }
}
