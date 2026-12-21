<?php

namespace App\Support\Tenancy;

/** Pour les tables rattachées à un cours : l'établissement est celui du cours. */
trait BelongsToInstitutionThroughCourse
{
    public static function bootBelongsToInstitutionThroughCourse(): void
    {
        static::addGlobalScope(new InstitutionScope('course'));
    }
}
