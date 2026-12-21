<?php

namespace App\Domain\Certification\Services;

use App\Domain\Certification\Models\Certificate;
use App\Support\QrCode;
use Barryvdh\DomPDF\Facade\Pdf;

final class CertificatePdf
{
    public function render(Certificate $certificate): string
    {
        return Pdf::loadView('pdf.certificate', [
            'data' => $certificate->data(),
            'issuedAt' => $certificate->issued_at->timezone(config('eduflow.timezone')),
            'url' => $certificate->verificationUrl(),
            'qrCode' => QrCode::dataUri($certificate->verificationUrl()),
            'fingerprint' => $certificate->payload_hash,
        ])->setPaper('a4', 'landscape')->output();
    }
}
