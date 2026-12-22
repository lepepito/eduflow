<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Community\Models\ForumPost;
use App\Domain\Community\Models\PrivateMessage;
use App\Domain\Content\Models\VideoNote;
use App\Domain\Grades\Models\Grade;
use App\Domain\Live\Models\LiveAttendance;
use App\Models\User;

/** Tout ce que la plateforme sait d'une personne, dans un format réutilisable (§8). */
final class ExportPersonalData
{
    /** @return array<string, mixed> */
    public function __invoke(User $user): array
    {
        $user->load('institution', 'roles', 'accommodation');

        return [
            'exporte_le' => now()->toIso8601String(),
            'profil' => [
                'nom' => $user->name,
                'email' => $user->email,
                'numero_inscription' => $user->registration_number,
                'langue' => $user->locale,
                'etablissement' => $user->institution?->name,
                'roles' => $user->roles->pluck('name'),
                'temps_additionnel_pourcent' => $user->accommodation?->extra_time_percent,
                'cree_le' => $user->created_at,
                'derniere_visite' => $user->last_seen_at,
            ],
            'inscriptions' => $user->enrollments()->with('course:id,title')->get()->map(fn (Enrollment $e) => [
                'cours' => $e->course->title,
                'statut' => $e->status,
                'progression_pourcent' => $e->progress_percent,
                'inscrit_le' => $e->created_at,
            ]),
            'notes_publiees' => $user->grades()->published()->with('course:id,title', 'evaluation:id,title')->get()->map(fn (Grade $g) => [
                'cours' => $g->course->title,
                'evaluation' => $g->evaluation->title ?? 'Note finale',
                'note_sur_20' => $g->value,
                'publiee_le' => $g->published_at,
            ]),
            'certificats' => $user->certificates()->get()->map(fn (Certificate $c) => [...$c->data(), 'statut' => $c->status]),
            'classes_en_direct' => LiveAttendance::where('user_id', $user->id)->join('live_sessions', 'live_sessions.id', '=', 'live_attendances.live_session_id')
                ->get(['live_sessions.title as classe', 'joined_at as entree', 'seconds as secondes_en_classe', 'consented_at as accord_enregistrement']),
            'messages_forum' => ForumPost::where('user_id', $user->id)->get(['body', 'created_at']),
            'messages_prives_envoyes' => PrivateMessage::where('user_id', $user->id)->get(['body', 'created_at']),
            'notes_video' => VideoNote::where('user_id', $user->id)->get(['at_seconds', 'body', 'created_at']),
        ];
    }
}
