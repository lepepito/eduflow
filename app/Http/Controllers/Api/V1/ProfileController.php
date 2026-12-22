<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends ApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing('institution', 'roles', 'accommodation');

        return response()->json(['data' => [
            ...$user->only('id', 'name', 'email', 'registration_number', 'locale'),
            'roles' => $user->roles->pluck('name'),
            'institution' => $user->institution?->only('id', 'name', 'city'),
            'extra_time_percent' => $user->extraTimePercent(),
        ]]);
    }
}
