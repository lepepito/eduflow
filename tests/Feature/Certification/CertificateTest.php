<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Certification\Actions\IssueCertificate;
use App\Domain\Certification\Actions\RevokeCertificate;
use App\Domain\Certification\Services\CertificateSigner;
use App\Domain\Certification\Services\CertificateVerifier;
use App\Domain\Identity\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->course = Course::factory()->published()->create();
    $this->certificate = app(IssueCertificate::class)($this->course, enrolled($this->course));
    $this->verifier = app(CertificateVerifier::class);
});

it('délivre un certificat numéroté, signé et vérifiable', function () {
    expect($this->certificate->number)->toBe('EDU-'.now()->year.'-000001')
        ->and(strlen($this->certificate->token))->toBe(32)
        ->and($this->verifier->verdict($this->certificate))->toBe('valid')
        ->and($this->certificate->data()['course'])->toBe($this->course->title);
});

it('numérote les certificats sans trou', function () {
    $next = app(IssueCertificate::class)($this->course, enrolled($this->course));

    expect($next->number)->toEndWith('-000002');
});

// Recette n°4 : un certificat modifié est détecté comme invalide.
it('détecte un certificat modifié directement en base', function (string $attack) {
    $forged = str_replace($this->certificate->data()['holder'], 'Un Imposteur', $this->certificate->payload);

    DB::table('certificates')->where('id', $this->certificate->id)->update(match ($attack) {
        'nom changé' => ['payload' => $forged],
        'nom et empreinte changés' => ['payload' => $forged, 'payload_hash' => hash('sha256', $forged)],
        'signé avec une autre clé' => [
            'payload' => $forged,
            'payload_hash' => hash('sha256', $forged),
            'signature' => CertificateSigner::fromSecret('autre-secret')->sign($forged),
        ],
    });

    expect($this->verifier->verdict($this->certificate->fresh()))->toBe('invalid');
})->with(['nom changé', 'nom et empreinte changés', 'signé avec une autre clé']);

it('détecte un PDF retouché', function () {
    $pdf = Storage::disk('local')->get($this->certificate->pdf_path);

    expect($this->verifier->isOriginalFile($this->certificate, $pdf))->toBeTrue()
        ->and($this->verifier->isOriginalFile($this->certificate, $pdf.' '))->toBeFalse()
        ->and($this->verifier->findByFile($pdf)?->id)->toBe($this->certificate->id)
        ->and($this->verifier->findByFile('un autre fichier'))->toBeNull();
});

it('laisse un certificat révoqué vérifiable', function () {
    app(RevokeCertificate::class)($this->certificate, 'Fraude établie par le jury', member($this->course, Role::Manager));

    expect($this->verifier->verdict($this->certificate->fresh()))->toBe('revoked');
});
