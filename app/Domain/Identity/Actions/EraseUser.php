<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Droit à l'effacement (§8) : tout ce qui identifie la personne disparaît.
 *
 * La ligne reste, sans nom, car des notes publiées et un journal d'examen y sont rattachés et doivent
 * être conservés. Un certificat délivré garde son contenu signé, sinon il ne serait plus vérifiable.
 */
final class EraseUser
{
    public function __invoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            ActivityLog::record('user.erased', $user, by: $user);

            $user->notifications()->delete();
            $user->accommodation()->delete();
            DB::table('video_notes')->where('user_id', $user->id)->delete();
            DB::table('private_messages')->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $user->forceFill([
                'name' => __('Compte supprimé'),
                'email' => "supprime-{$user->id}@eduflow.invalid",
                'registration_number' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'is_active' => false,
            ])->save();
        });
    }
}
