<?php

namespace App\Http\Middleware;

use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Assessment\Services\GradingQueue;
use App\Domain\Community\Models\Conversation;
use App\Domain\Grades\Enums\AppealStatus;
use App\Domain\Grades\Models\Appeal;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Services\DisplayFormats;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * Données partagées par toutes les pages.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'formats' => fn () => DisplayFormats::of($request->user()?->institution),
            'auth' => ['user' => fn () => $this->user($request->user())],
            // La page d'examen n'a ni menu ni cloche : une promotion entière l'ouvre à la même minute.
            ...($request->routeIs('exam.show') ? [] : $this->badges($request)),
        ];
    }

    /** @return array<string, mixed> */
    private function badges(Request $request): array
    {
        return [
            'unread' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
            // Conversations où l'on m'a écrit depuis ma dernière lecture. Null : pas de messagerie sans établissement.
            'mail' => fn () => $request->user()?->institution_id === null ? null : Conversation::unreadBy($request->user())->count(),
            // Pastilles du menu : ce qui attend cette personne.
            'pending' => fn () => $this->pending($request->user()),
        ];
    }

    /** @return array<string, int> */
    private function pending(?User $user): array
    {
        return array_filter([
            'grading' => $user?->hasRole(Role::Trainer) ? app(GradingQueue::class)->pendingCount($user) : 0,
            'rooms' => $user?->hasRole(Role::Trainer) ? ExamRoom::where('proctor_id', $user->id)->count() : 0,
            'appeals' => $user?->hasRole(Role::Manager) ? Appeal::where('status', AppealStatus::Open)->whereHas('grade')->count() : 0,
        ]);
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
        ];
    }
}
