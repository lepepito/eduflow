<?php

namespace App\Domain\Assessment\Policies;

use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Identity\Enums\Role;
use App\Models\User;

class QuestionBankPolicy
{
    public function update(User $user, QuestionBank $bank): bool
    {
        return $user->hasRole(Role::Trainer)
            && ($bank->owner_id === $user->id || ($bank->course !== null && $user->teaches($bank->course)));
    }
}
