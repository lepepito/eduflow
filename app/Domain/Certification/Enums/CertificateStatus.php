<?php

namespace App\Domain\Certification\Enums;

/** État d'un certificat. */
enum CertificateStatus: string
{
    case Valid = 'valid';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Valid => 'Valide',
            self::Revoked => 'Révoqué',
        };
    }
}
