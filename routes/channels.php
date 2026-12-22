<?php

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Community\Models\ForumThread;
use App\Domain\Identity\Enums\Role;
use App\Domain\Live\Models\LiveSession;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/** Les messages privés qu'une personne reçoit. */
Broadcast::channel('user.{id}', fn (User $user, int $id) => $user->id === $id);

/** La copie d'un candidat : échéance modifiée, copie fermée. */
Broadcast::channel('attempt.{attempt}', fn (User $user, Attempt $attempt) => $attempt->user_id === $user->id);

/** Les annonces d'une salle, pour les candidats qui y composent. */
Broadcast::channel('exam-room.{room}', fn (User $user, ExamRoom $room) => $room->attempts()->where('user_id', $user->id)->exists());

/** Le fil de la salle, réservé à son surveillant et aux responsables. */
Broadcast::channel('proctor.room.{room}', fn (User $user, ExamRoom $room) => $room->proctor_id === $user->id
    || ($user->hasRole(Role::Manager) && $room->evaluation !== null));

/** Un fil du forum, pour les membres du cours. */
Broadcast::channel('forum.{thread}', fn (User $user, ForumThread $thread) => $user->can('discuss', $thread->course));

// Canal de présence : la liste des personnes en classe est tenue par le serveur WebSocket.
Broadcast::channel('live.{session}', fn (User $user, LiveSession $session) => $user->can('join', $session)
    ? ['id' => $user->id, 'name' => $user->name, 'is_host' => $session->host_id === $user->id]
    : false);
