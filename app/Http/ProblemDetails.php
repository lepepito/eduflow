<?php

namespace App\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Toutes les erreurs de l'API ont la même forme : Problem Details (RFC 9457). */
final class ProblemDetails
{
    private const TITLES = [
        401 => ['unauthenticated', 'Jeton absent, inconnu ou expiré.'],
        403 => ['forbidden', 'Cette action n\'est pas permise avec ce compte.'],
        404 => ['not_found', 'Cette ressource n\'existe pas, ou n\'est pas visible avec ce compte.'],
        405 => ['method_not_allowed', 'Cette adresse n\'accepte pas cette méthode.'],
        409 => ['conflict', 'L\'état de la ressource ne permet pas cette action.'],
        422 => ['validation', 'Les données envoyées ne sont pas valables.'],
        429 => ['too_many_requests', 'Trop de requêtes. Réessayez dans un instant.'],
    ];

    public static function from(Throwable $error): JsonResponse
    {
        $status = match (true) {
            $error instanceof AuthenticationException => 401,
            $error instanceof ValidationException => $error->status,
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            default => 500,
        };
        [$reason, $title] = self::TITLES[$status] ?? ['server_error', 'Une erreur est survenue. Elle a été enregistrée.'];

        return self::make(
            $status,
            $reason,
            // Le message précis d'un refus volontaire ; jamais celui d'une panne, qui pourrait en dire trop.
            $error instanceof HttpExceptionInterface && $status === 409 && $error->getMessage() !== '' ? $error->getMessage() : __($title),
            $error instanceof ValidationException ? $error->errors() : [],
            $error instanceof HttpExceptionInterface ? $error->getHeaders() : [],
        );
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, mixed>  $headers
     */
    public static function make(int $status, string $reason, string $title, array $errors = [], array $headers = []): JsonResponse
    {
        return response()->json(
            array_filter(['type' => "https://eduflow.test/problems/{$reason}", 'title' => $title, 'status' => $status, 'reason' => $reason, 'errors' => $errors]),
            $status,
            [...$headers, 'Content-Type' => 'application/problem+json'],
        );
    }
}
