<?php

namespace App\Domain\Certification\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Certification\Enums\CertificateStatus;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Certificat numéroté et signé (E2).
 *
 * @property int $id
 * @property string $number
 * @property string $token
 * @property string $payload Texte canonique exact qui a été signé.
 * @property string $payload_hash
 * @property string $signature
 * @property string|null $pdf_path
 * @property string|null $pdf_sha256
 * @property CertificateStatus $status
 * @property Carbon $issued_at
 * @property Carbon|null $revoked_at
 * @property string|null $revocation_reason
 */
#[Unguarded]
class Certificate extends Model
{
    use BelongsToInstitution;

    protected function casts(): array
    {
        return [
            'status' => CertificateStatus::class,
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return array<string, string> */
    public function data(): array
    {
        return json_decode($this->payload, true) ?: [];
    }

    public function verificationUrl(): string
    {
        return route('certificates.verify', $this->token);
    }
}
