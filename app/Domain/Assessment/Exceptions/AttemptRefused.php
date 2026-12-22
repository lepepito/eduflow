<?php

namespace App\Domain\Assessment\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/** Le serveur refuse de démarrer, d'enregistrer ou de poursuivre une tentative. */
class AttemptRefused extends RuntimeException
{
    private function __construct(public readonly string $reason, string $message, public readonly int $httpStatus)
    {
        parent::__construct(__($message));
    }

    public static function notAllowed(string $reason, string $message): self
    {
        return new self($reason, $message, 403);
    }

    public static function closed(): self
    {
        return new self('closed', 'Cette copie est déjà remise.', 409);
    }

    public static function tooLate(): self
    {
        return new self('deadline_passed', 'Le temps est écoulé : la réponse est arrivée trop tard.', 409);
    }

    public function report(): bool
    {
        return false;
    }

    /** Format Problem Details (RFC 9457) pour les appels JSON de l'examen. */
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'type' => "https://eduflow.test/problems/{$this->reason}",
                'title' => $this->getMessage(),
                'status' => $this->httpStatus,
                'reason' => $this->reason,
            ], $this->httpStatus, ['Content-Type' => 'application/problem+json']);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return back();
    }
}
