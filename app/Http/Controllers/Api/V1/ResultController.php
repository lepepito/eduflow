<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Certification\Models\Certificate;
use App\Domain\Certification\Services\CertificateVerifier;
use App\Domain\Grades\Models\Grade;
use App\Http\Resources\CertificateResource;
use App\Http\Resources\GradeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Notes publiées et certificats (C9, E2). */
class ResultController extends ApiController
{
    public function grades(Request $request): AnonymousResourceCollection
    {
        $course = $request->validate(['filter.course' => ['nullable', 'string']])['filter']['course'] ?? null;
        $query = Grade::published()->where('user_id', $request->user()->id)
            ->with('course:id,slug,title,code,institution_id', 'evaluation:id,title', 'rectifications')
            ->when($course, fn ($q) => $q->whereRelation('course', 'slug', $course));

        return GradeResource::collection($this->page($request, $query, ['published_at' => 'published_at', 'value' => 'value'], '-published_at'));
    }

    public function certificates(Request $request): AnonymousResourceCollection
    {
        return CertificateResource::collection($this->page($request, $request->user()->certificates()->getQuery(), ['issued_at' => 'issued_at'], '-issued_at'));
    }

    /** Vérification publique. Un jeton inconnu et un certificat falsifié donnent la même réponse (§8). */
    public function verify(string $token, CertificateVerifier $verifier): JsonResponse
    {
        $certificate = Certificate::withoutGlobalScopes()->where('token', $token)->first();
        $verdict = $certificate === null ? CertificateVerifier::INVALID : $verifier->verdict($certificate);

        return response()->json(['data' => $verdict === CertificateVerifier::INVALID
            ? ['verdict' => $verdict]
            : ['verdict' => $verdict, 'certificate' => (new CertificateResource($certificate))->resolve()]]);
    }
}
