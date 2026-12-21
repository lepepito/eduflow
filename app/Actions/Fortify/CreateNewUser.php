<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'institution_id' => ['required', Rule::exists(Institution::class, 'id')],
        ])->validate();

        // Une inscription libre crée toujours un compte apprenant : les autres rôles sont donnés par l'administrateur.
        return DB::transaction(fn (): User => User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'institution_id' => $input['institution_id'],
            'locale' => app()->getLocale(),
        ])->assignRole(Role::Learner));
    }
}
