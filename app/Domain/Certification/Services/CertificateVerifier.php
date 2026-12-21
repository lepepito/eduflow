<?php

namespace App\Domain\Certification\Services;

use App\Domain\Certification\Enums\CertificateStatus;
use App\Domain\Certification\Models\Certificate;

/** Répond à la seule question qui compte pour un recruteur : ce certificat est-il authentique ? */
final class CertificateVerifier
{
    public const VALID = 'valid';

    public const REVOKED = 'revoked';

    public const INVALID = 'invalid';

    public function __construct(private readonly CertificateSigner $signer) {}

    /** Un certificat révoqué reste vérifiable et affiche son statut (§6). */
    public function verdict(Certificate $certificate): string
    {
        $isAuthentic = hash_equals($certificate->payload_hash, hash('sha256', $certificate->payload))
            && $this->signer->verify($certificate->payload, $certificate->signature);

        return match (true) {
            ! $isAuthentic => self::INVALID,
            $certificate->status === CertificateStatus::Revoked => self::REVOKED,
            default => self::VALID,
        };
    }

    /** Un PDF retouché, même d'un seul octet, n'a plus la même empreinte. */
    public function isOriginalFile(Certificate $certificate, string $contents): bool
    {
        return $certificate->pdf_sha256 !== null
            && hash_equals($certificate->pdf_sha256, hash('sha256', $contents));
    }

    public function findByFile(string $contents): ?Certificate
    {
        return Certificate::where('pdf_sha256', hash('sha256', $contents))->first();
    }
}
