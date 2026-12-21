<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Certification\Models\Certificate;
use App\Http\Controllers\Controller;
use App\Support\QrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('learn/Certificates', [
            'certificates' => $request->user()->certificates()->latest('issued_at')->get()->map(fn (Certificate $c) => [
                'id' => $c->id,
                'data' => $c->data(),
                'status' => $c->status,
                'issued_at' => $c->issued_at,
                'url' => $c->verificationUrl(),
                'qr_code' => QrCode::dataUri($c->verificationUrl()),
                'revocation_reason' => $c->revocation_reason,
            ]),
        ]);
    }

    public function download(Request $request, Certificate $certificate): StreamedResponse
    {
        abort_unless($certificate->user_id === $request->user()->id && $certificate->pdf_path !== null, 404);

        return Storage::disk('local')->download($certificate->pdf_path, "certificat-{$certificate->number}.pdf");
    }
}
