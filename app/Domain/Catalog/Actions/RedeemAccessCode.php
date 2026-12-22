<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\EnrollmentSource;
use App\Domain\Catalog\Models\AccessCode;
use App\Domain\Catalog\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Inscrit un apprenant avec un code d'accès, sans jamais dépasser le quota du code (A3). */
final class RedeemAccessCode
{
    public function __construct(private readonly EnrollLearner $enroll) {}

    public function __invoke(User $user, string $code): Enrollment
    {
        return DB::transaction(function () use ($user, $code): Enrollment {
            $accessCode = AccessCode::where('code', strtoupper(trim($code)))
                ->whereHas('course')
                ->lockForUpdate()
                ->first();

            if ($accessCode === null) {
                throw ValidationException::withMessages(['code' => __('Ce code n\'existe pas. Vérifiez les caractères saisis.')]);
            }

            if ($user->isEnrolledIn($accessCode->course)) {
                throw ValidationException::withMessages(['code' => __('Vous êtes déjà inscrit à ce cours.')]);
            }

            if (! $accessCode->isUsable()) {
                throw ValidationException::withMessages(['code' => __('Ce code a expiré ou a déjà été utilisé par tout le groupe.')]);
            }

            $accessCode->increment('used_count');

            return ($this->enroll)($user, $accessCode->course, EnrollmentSource::Code, $accessCode->group);
        });
    }
}
