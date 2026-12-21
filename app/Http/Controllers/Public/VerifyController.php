<?php

namespace App\Http\Controllers\Public;

use App\Domain\Certification\Models\Certificate;
use App\Domain\Certification\Services\CertificateSigner;
use App\Domain\Certification\Services\CertificateVerifier;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Vérification publique d'un certificat, par son QR code ou en déposant le PDF (E2). */
class VerifyController extends Controller
{
    public function __construct(private readonly CertificateVerifier $verifier) {}

    public function index(): Response
    {
        return $this->page(null);
    }

    public function show(string $token): Response
    {
        // Un jeton inconnu donne la même réponse qu'un certificat faux : rien à apprendre en essayant au hasard.
        return $this->page($this->result(Certificate::withoutGlobalScopes()->where('token', $token)->first()));
    }

    public function file(Request $request): Response
    {
        $request->validate(['file' => ['required', 'file', 'max:5120']]);

        $contents = (string) $request->file('file')->get();
        $token = $request->string('token')->toString();

        // Depuis la page d'un certificat, on compare le fichier à ce certificat précis.
        $certificate = $token === ''
            ? $this->verifier->findByFile($contents)
            : Certificate::withoutGlobalScopes()->where('token', $token)->first();

        $isOriginal = $certificate !== null && $this->verifier->isOriginalFile($certificate, $contents);

        return $this->page([
            ...$this->result($isOriginal ? $certificate : null),
            'file' => $request->file('file')->getClientOriginalName(),
        ]);
    }

    /** @return array<string, mixed> */
    private function result(?Certificate $certificate): array
    {
        if ($certificate === null) {
            return ['verdict' => CertificateVerifier::INVALID];
        }

        $verdict = $this->verifier->verdict($certificate);

        // Les données d'un certificat falsifié ne sont jamais affichées comme si elles étaient vraies.
        if ($verdict === CertificateVerifier::INVALID) {
            return ['verdict' => $verdict];
        }

        return [
            'verdict' => $verdict,
            'token' => $certificate->token,
            'data' => $certificate->data(),
            'fingerprint' => $certificate->payload_hash,
            'revoked_at' => $certificate->revoked_at,
            'revocation_reason' => $certificate->revocation_reason,
        ];
    }

    /** @param array<string, mixed>|null $result */
    private function page(?array $result): Response
    {
        return Inertia::render('public/Verify', [
            'result' => $result,
            'publicKey' => app(CertificateSigner::class)->publicKey(),
        ]);
    }
}
