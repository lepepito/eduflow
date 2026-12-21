<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Certification\Actions\RevokeCertificate;
use App\Domain\Certification\Enums\CertificateStatus;
use App\Domain\Certification\Models\Certificate;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CertificateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('manage/Certificates', [
            'certificates' => Certificate::latest('issued_at')->limit(200)->get()->map(fn (Certificate $c) => [
                ...$c->only('id', 'number', 'status', 'issued_at', 'revoked_at', 'revocation_reason'),
                'holder' => $c->data()['holder'] ?? '',
                'course' => $c->data()['course'] ?? '',
                'url' => $c->verificationUrl(),
            ]),
        ]);
    }

    public function revoke(Request $request, Certificate $certificate, RevokeCertificate $revoke): RedirectResponse
    {
        abort_unless($certificate->status === CertificateStatus::Valid, 409);
        $revoke($certificate, $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']])['reason'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Certificat révoqué. Sa page de vérification l\'affiche déjà.')]);

        return back();
    }
}
