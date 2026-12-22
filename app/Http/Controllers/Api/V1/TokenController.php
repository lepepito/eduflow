<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\ProblemDetails;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Jetons d'accès (§9). Un jeton d'accès vit une heure ; un jeton de renouvellement, trente jours, et ne sert
 * qu'une fois : il est remplacé à chaque usage.
 */
class TokenController extends ApiController
{
    private const ACCESS_MINUTES = 60;

    private const REFRESH_DAYS = 30;

    /** Empreinte comparée quand l'adresse est inconnue : la réponse prend le même temps que pour un vrai compte. */
    private const DUMMY_HASH = '$2y$12$M2cBZzfOC7ilMloHsUd6yeSxSK.KhkzbS6WhBi/zyE1JBr35IxExq';

    public function store(Request $request, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:20'],
        ]);
        $user = User::where('email', $data['email'])->first();
        $matches = Hash::check($data['password'], $user->password ?? self::DUMMY_HASH);

        if ($user === null || ! $matches || ! $user->is_active) {
            return ProblemDetails::make(401, 'invalid_credentials', __('Adresse ou mot de passe incorrect.'));
        }

        if ($user->two_factor_confirmed_at !== null && ! $twoFactor->verify(decrypt($user->two_factor_secret), $data['code'] ?? '')) {
            return ProblemDetails::make(401, 'two_factor_required', __('Ajoutez le code à six chiffres de votre application, dans « code ».'));
        }

        return $this->issue($user, $data['device'], 201);
    }

    public function refresh(Request $request): JsonResponse
    {
        /** @var PersonalAccessToken $token */
        $token = $request->user()->currentAccessToken();

        return $this->issue($request->user(), $token->name, 200);
    }

    /** Déconnecte cet appareil. */
    public function destroy(Request $request): Response
    {
        $this->forget($request->user(), $request->user()->currentAccessToken()->name);

        return response()->noContent();
    }

    private function issue(User $user, string $device, int $status): JsonResponse
    {
        $this->forget($user, $device);

        return response()->json(['data' => [
            'token_type' => 'Bearer',
            'access_token' => $user->createToken($device, ['access'], now()->addMinutes(self::ACCESS_MINUTES))->plainTextToken,
            'expires_in' => self::ACCESS_MINUTES * 60,
            'refresh_token' => $user->createToken($device, ['refresh'], now()->addDays(self::REFRESH_DAYS))->plainTextToken,
        ]], $status);
    }

    private function forget(User $user, string $device): void
    {
        $user->tokens()->where('name', $device)->delete();
    }
}
