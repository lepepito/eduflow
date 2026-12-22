<?php

namespace App\Providers;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureDefaults();
        Inertia::handleExceptionsUsing($this->errorPage(...));

        // `composer run dev` lance aussi le temps réel et le planificateur.
        DevCommands::artisan('reverb:start', 'reverb');
        DevCommands::artisan('schedule:work', 'schedule');
    }

    /** Pages d'erreur dans le style de l'application, avec le menu et la langue de la personne. */
    private function errorPage(ExceptionResponse $error): ExceptionResponse|Response|null
    {
        if ($error->request->expectsJson() || $error->request->is('api/v1/*') || ! in_array($error->statusCode(), [403, 404, 419, 429, 503], true)) {
            return null;
        }

        if ($error->statusCode() === 419) {
            return back()->with('status', __('La page a expiré. Réessayez.'));
        }

        SetLocale::apply($error->request);

        return $error->usingMiddleware(HandleInertiaRequests::class)
            ->render('public/Error', ['status' => $error->statusCode()])
            ->withSharedData();
    }

    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // En développement, une relation oubliée (requêtes en cascade) lève une erreur au lieu de ralentir la page.
        Model::preventLazyLoading(app()->runningUnitTests());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
