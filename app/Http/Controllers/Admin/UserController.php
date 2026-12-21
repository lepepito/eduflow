<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Models\Institution;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Comptes, rôles et aménagements d'épreuve. */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'role' => ['nullable', Rule::enum(Role::class)], 'institution' => ['nullable', 'integer']]);

        return Inertia::render('admin/Users', [
            'users' => User::with('roles:id,name', 'institution:id,name', 'accommodation')
                ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('registration_number', 'like', "%{$q}%")))
                ->when($filters['role'] ?? null, fn ($query, $role) => $query->role($role))
                ->when($filters['institution'] ?? null, fn ($query, $id) => $query->where('institution_id', $id))
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (User $user) => [
                    ...$user->only('id', 'name', 'email', 'registration_number', 'is_active', 'last_seen_at', 'institution_id'),
                    'institution' => $user->institution?->name,
                    'roles' => $user->roles->pluck('name'),
                    'has_two_factor' => $user->two_factor_confirmed_at !== null,
                    'extra_time_percent' => $user->extraTimePercent(),
                ]),
            'filters' => $filters,
            'institutions' => Institution::orderBy('name')->get(['id', 'name']),
            'roles' => array_map(fn (Role $role) => ['value' => $role->value, 'label' => $role->label()], Role::cases()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $user = DB::transaction(function () use ($data): User {
            // Mot de passe inconnu de tous : la personne le choisit avec le lien reçu par e-mail.
            $user = User::create([...collect($data)->except('roles', 'extra_time_percent')->all(), 'password' => Str::random(40)]);
            $this->sync($user, $data);
            ActivityLog::record('user.created', $user, ['name' => $user->name, 'roles' => $data['roles']]);

            return $user;
        });

        Password::sendResetLink(['email' => $user->email]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Compte créé. Un lien pour choisir le mot de passe part par e-mail.')]);

        return back();
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        // L'administrateur ne peut pas se retirer lui-même l'accès par erreur.
        if ($user->is($request->user()) && (! $data['is_active'] || ! in_array(Role::Admin->value, $data['roles'], true))) {
            return back()->withErrors(['roles' => __('Vous ne pouvez pas retirer votre propre accès.')]);
        }

        DB::transaction(function () use ($user, $data): void {
            $user->update(collect($data)->except('roles', 'extra_time_percent')->all());
            $this->sync($user, $data);
            ActivityLog::record('user.updated', $user, ['name' => $user->name, 'roles' => $data['roles'], 'active' => $data['is_active']]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Compte enregistré.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'registration_number' => ['nullable', 'string', 'max:50'],
            // Seul un administrateur peut n'appartenir à aucun établissement.
            'institution_id' => [Rule::requiredIf(! in_array(Role::Admin->value, (array) $request->input('roles'), true)), 'nullable', Rule::exists('institutions', 'id')],
            'is_active' => ['required', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::enum(Role::class)],
            'extra_time_percent' => ['required', 'integer', 'between:0,100'],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function sync(User $user, array $data): void
    {
        $user->syncRoles($data['roles']);
        $data['extra_time_percent'] > 0
            ? $user->accommodation()->updateOrCreate([], ['extra_time_percent' => $data['extra_time_percent'], 'granted_by' => auth()->id()])
            : $user->accommodation()->delete();
    }
}
