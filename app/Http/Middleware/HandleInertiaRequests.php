<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** Données partagées par toutes les pages. @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'auth' => ['user' => fn () => $this->user($request->user())],
            'unread' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array<string, mixed>|null */
    private function user(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $user->loadMissing('institution', 'roles');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'locale' => $user->locale,
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            'roles' => $user->roles->pluck('name')->all(),
            'role_label' => $user->mainRole()->label(),
            'home' => route($user->mainRole()->home()),
            'institution' => $user->institution?->only('id', 'name', 'city'),
            'can_teach' => $user->hasRole(Role::Trainer),
        ];
    }
}
