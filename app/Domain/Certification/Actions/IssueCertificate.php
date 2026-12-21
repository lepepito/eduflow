<?php

namespace App\Domain\Certification\Actions;

use App\Domain\Catalog\Models\Course;
use App\Domain\Certification\Enums\CertificateStatus;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Certification\Services\CertificatePdf;
use App\Domain\Certification\Services\CertificateSigner;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use App\Models\User;
use App\Support\Sequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Délivre le certificat d'un apprenant reçu : numéro, signature, PDF et empreinte (E2). */
final class IssueCertificate
{
    public function __construct(
        private readonly CertificateSigner $signer,
        private readonly CertificatePdf $pdf,
    ) {}

    public function __invoke(Course $course, User $user): Certificate
    {
        $existing = Certificate::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->where('status', CertificateStatus::Valid)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $certificate = DB::transaction(function () use ($course, $user): Certificate {
            $issuedAt = now();
            $number = Sequence::next('EDU');

            $payload = $this->signer->canonical([
                'number' => $number,
                'holder' => $user->name,
                'course' => $course->title,
                'institution' => $course->institution->name,
                'hours' => (string) $course->hours,
                'issued_on' => $issuedAt->toDateString(),
            ]);

            $certificate = Certificate::create([
                'institution_id' => $course->institution_id,
                'user_id' => $user->id,
                'course_id' => $course->id,
                'number' => $number,
                'token' => bin2hex(random_bytes(16)),
                'payload' => $payload,
                'payload_hash' => hash('sha256', $payload),
                'signature' => $this->signer->sign($payload),
                'issued_at' => $issuedAt,
            ]);

            $contents = $this->pdf->render($certificate);
            $path = "certificates/{$certificate->token}.pdf";
            Storage::disk('local')->put($path, $contents);
            $certificate->update(['pdf_path' => $path, 'pdf_sha256' => hash('sha256', $contents)]);

            ActivityLog::record('certificate.issued', $certificate, ['number' => $number, 'learner' => $user->name]);

            return $certificate;
        });

        $user->notify(new AppNotice(
            title: 'Votre certificat est prêt',
            body: 'Vous avez validé « :course ».',
            url: route('learn.certificates'),
            icon: 'certificate',
            params: ['course' => $course->title],
        ));

        return $certificate;
    }
}
