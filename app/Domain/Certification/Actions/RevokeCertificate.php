<?php

namespace App\Domain\Certification\Actions;

use App\Domain\Certification\Enums\CertificateStatus;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Identity\Models\ActivityLog;
use App\Models\User;

/** Révoque un certificat. Sa page publique reste en ligne et affiche la révocation (§6). */
final class RevokeCertificate
{
    public function __invoke(Certificate $certificate, string $reason, User $by): void
    {
        $certificate->update([
            'status' => CertificateStatus::Revoked,
            'revoked_at' => now(),
            'revoked_by' => $by->id,
            'revocation_reason' => $reason,
        ]);

        ActivityLog::record('certificate.revoked', $certificate, [
            'number' => $certificate->number,
            'reason' => $reason,
        ], $by);
    }
}
