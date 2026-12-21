<?php

use App\Domain\Identity\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role as RoleModel;

/** Les cinq rôles font partie de l'application, pas des données de démonstration. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value, 'web');
        }
    }

    public function down(): void
    {
        RoleModel::query()->delete();
    }
};
