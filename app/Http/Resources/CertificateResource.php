<?php

namespace App\Http\Resources;

use App\Domain\Certification\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Certificate */
class CertificateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'status' => $this->status,
            'issued_at' => $this->issued_at,
            'data' => $this->data(),
            'verification_url' => $this->verificationUrl(),
            'revoked_at' => $this->revoked_at,
            'revocation_reason' => $this->revocation_reason,
        ];
    }
}
