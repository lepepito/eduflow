<?php

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/** La copie d'un candidat : échéance modifiée, copie fermée. */
Broadcast::channel('attempt.{attempt}', fn (User $user, Attempt $attempt) => $attempt->user_id === $user->id);

/** Les annonces d'une salle, pour les candidats qui y composent. */
Broadcast::channel('exam-room.{room}', fn (User $user, ExamRoom $room) => $room->attempts()->where('user_id', $user->id)->exists());

/** Le fil de la salle, réservé à son surveillant et aux responsables. */
Broadcast::channel('proctor.room.{room}', fn (User $user, ExamRoom $room) => $room->proctor_id === $user->id
    || ($user->hasRole(Role::Manager) && $room->evaluation !== null));
