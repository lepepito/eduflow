<?php

namespace App\Domain\Identity\Enums;

/** Les cinq rôles du cahier des charges (§4). */
enum Role: string
{
    case Learner = 'learner';
    case Trainer = 'trainer';
    case Manager = 'manager';
    case Proctor = 'proctor';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Learner => 'Apprenant',
            self::Trainer => 'Formateur',
            self::Manager => 'Responsable pédagogique',
            self::Proctor => 'Surveillant',
            self::Admin => 'Administrateur',
        };
    }

    /** Page d'accueil de l'espace de ce rôle. */
    public function home(): string
    {
        return match ($this) {
            self::Learner => 'learn.dashboard',
            self::Trainer => 'teach.dashboard',
            self::Manager => 'manage.dashboard',
            self::Proctor => 'proctor.dashboard',
            self::Admin => 'admin.dashboard',
        };
    }
}
