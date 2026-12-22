<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Langue des textes : celle du compte, sinon celle choisie par le visiteur ou demandée à l'API, sinon le français. */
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
        $locale = $request->user()?->locale
            ?? $request->cookie('locale')
            ?? ($request->is('api/v1/*') ? $request->getPreferredLanguage(config('eduflow.locales')) : null);

        if (in_array($locale, config('eduflow.locales'), true)) {
            app()->setLocale($locale);
        }
    }
}
