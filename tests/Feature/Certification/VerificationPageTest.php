<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Certification\Actions\IssueCertificate;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Identity\Enums\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $course = Course::factory()->published()->create();
    $this->manager = member($course, Role::Manager);
    $this->certificate = app(IssueCertificate::class)($course, enrolled($course));
    $this->pdf = fn () => Storage::disk('local')->get($this->certificate->pdf_path);
});

it('se vérifie sans compte', function () {
    $this->get(route('certificates.verify', $this->certificate->token))->assertOk()
        ->assertInertia(fn ($page) => $page->where('result.verdict', 'valid')->where('result.data.number', $this->certificate->number));
    $this->get(route('certificates.verify', 'jeton-inconnu'))->assertInertia(fn ($page) => $page->where('result.verdict', 'invalid'));
});

it('compare le PDF déposé, octet par octet', function () {
    $genuine = UploadedFile::fake()->createWithContent('certificat.pdf', ($this->pdf)());
    $altered = UploadedFile::fake()->createWithContent('certificat.pdf', ($this->pdf)().' ');

    $this->post(route('certificates.file'), ['file' => $genuine])->assertInertia(fn ($page) => $page->where('result.verdict', 'valid'));
    $this->post(route('certificates.file'), ['file' => $altered])->assertInertia(fn ($page) => $page->where('result.verdict', 'invalid'));
});

it('affiche publiquement une révocation et son motif', function () {
    $this->actingAs($this->manager)->post(route('manage.certificates.revoke', $this->certificate), ['reason' => 'Erreur sur le nom du titulaire'])->assertRedirect();

    $this->get(route('certificates.verify', $this->certificate->token))
        ->assertInertia(fn ($page) => $page->where('result.verdict', 'revoked')->where('result.revocation_reason', 'Erreur sur le nom du titulaire'));
    expect(Certificate::withoutGlobalScopes()->sole()->revoked_at)->not->toBeNull();
});
