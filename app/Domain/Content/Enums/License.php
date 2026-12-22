<?php

namespace App\Domain\Content\Enums;

/** Droits d'auteur d'une ressource (B5). */
enum License: string
{
    case Own = 'own';
    case Permission = 'permission';
    case CreativeCommons = 'cc_by';
    case CreativeCommonsShareAlike = 'cc_by_sa';
    case PublicDomain = 'public_domain';

    /** Une œuvre d'autrui doit citer son auteur, sauf dans le domaine public. */
    public function requiresCredit(): bool
    {
        return in_array($this, [self::Permission, self::CreativeCommons, self::CreativeCommonsShareAlike], true);
    }
}
