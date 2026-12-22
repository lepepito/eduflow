<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Langue de l'interface : celle du compte, sinon celle choisie par le visiteur, sinon le français. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        self::apply($request);

        return $next($request);
    }

    /** Aussi appelé par la page d'erreur : une adresse introuvable s'arrête avant ce middleware. */
    public static function apply(Request $request): void
    {
        $locale = $request->user()?->locale ?? $request->cookie('locale');

        if (in_array($locale, config('eduflow.locales'), true)) {
            app()->setLocale($locale);
        }
    }
}
