<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Cloisonnement par établissement : une requête faite par un utilisateur rattaché
 * à un établissement ne voit jamais les lignes d'un autre.
 *
 * @implements Scope<Model>
 */
class InstitutionScope implements Scope
{
    /** @param string|null $through Relation qui porte l'établissement, ou null si la table le porte elle-même. */
    public function __construct(private readonly ?string $through = null) {}

    public function apply(Builder $builder, Model $model): void
    {
        $institutionId = self::currentInstitutionId();

        if ($institutionId === null) {
            return;
        }

        if ($this->through !== null) {
            // La relation visée porte elle-même ce filtre.
            $builder->whereHas($this->through);

            return;
        }

        $builder->where($model->qualifyColumn('institution_id'), $institutionId);
    }

    public static function currentInstitutionId(): ?int
    {
        // hasUser() ne déclenche pas la connexion : pas de boucle pendant l'authentification.
        return Auth::hasUser() ? Auth::user()->institution_id : null;
    }
}
