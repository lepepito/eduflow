<?php

namespace App\Providers;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Events\AttemptGraded;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Certification\Services\CertificateSigner;
use App\Domain\Commerce\Gateways\PaymentGateway;
use App\Domain\Commerce\Gateways\SimulatedGateway;
use App\Domain\Grades\Actions\RefreshFinalGrade;
use App\Domain\Learning\Actions\AwardBadges;
use App\Domain\Learning\Actions\RecordLessonActivity;
use App\Domain\Learning\Events\CourseCompleted;
use App\Domain\Learning\Events\ProgressMade;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/** Relie les domaines entre eux : services, politiques d'accès et réactions aux événements. */
class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CertificateSigner::class, fn () => CertificateSigner::fromSecret(
            config('eduflow.certificates.secret') ?: (string) config('app.key'),
        ));

        $this->app->singleton(SimulatedGateway::class, fn () => new SimulatedGateway(
            config('eduflow.payments.secret') ?: (string) config('app.key'),
        ));

        $this->app->bind(PaymentGateway::class, SimulatedGateway::class);
    }

    public function boot(): void
    {
        // App\Domain\Catalog\Models\Course => App\Domain\Catalog\Policies\CoursePolicy
        Gate::guessPolicyNamesUsing(fn (string $model) => str_replace('\\Models\\', '\\Policies\\', $model).'Policy');
        Factory::guessFactoryNamesUsing(fn (string $model) => 'Database\\Factories\\'.class_basename($model).'Factory');

        // Derrière un proxy, l'adresse du visiteur et le HTTPS d'origine sont dans les en-têtes.
        if ($proxies = config('eduflow.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        $this->configureRateLimits();
        // Un compte désactivé perd aussitôt l'accès à l'API.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid) => $isValid && $token->tokenable instanceof User && $token->tokenable->is_active);
        $this->connectDomains();
    }

    private function configureRateLimits(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by('api:'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(30)->by('messages:'.$request->user()?->id));
        // Par copie : un signe de vie toutes les 10 s, plus un enregistrement à chaque changement de réponse.
        RateLimiter::for('exam', fn (Request $request) => Limit::perMinute(240)->by('exam:'.$request->route('attempt')));
        // Contre l'énumération des certificats (§8).
        RateLimiter::for('verify', fn (Request $request) => Limit::perMinute(30)->by('verify:'.$request->ip()));
        RateLimiter::for('codes', fn (Request $request) => Limit::perMinute(10)->by('codes:'.$request->user()?->id));
    }

    private function connectDomains(): void
    {
        // Un quiz réussi termine la leçon qui le contient, ce qui peut débloquer la suite du cours.
        Event::listen(function (AttemptGraded $event): void {
            $attempt = $event->attempt;
            $evaluation = $attempt->evaluation;

            if ($evaluation->kind !== EvaluationKind::Quiz) {
                return;
            }

            $lesson = Lesson::where('evaluation_id', $evaluation->id)
                ->whereRelation('module', 'course_version_id', $evaluation->course->current_version_id)
                ->first();

            if ($lesson !== null && $attempt->score >= (float) $evaluation->pass_score) {
                app(RecordLessonActivity::class)($attempt->user, $evaluation->course, $lesson, completed: true);
            }

            app(RefreshFinalGrade::class)($evaluation->course, $attempt->user);
            ProgressMade::dispatch($attempt->user, $evaluation->course);
        });

        Event::listen(fn (ProgressMade $event) => app(AwardBadges::class)($event->learner, $event->course));

        // Un cours terminé fait avancer la note finale (participation) et, sans jury, délivre le certificat.
        Event::listen(function (CourseCompleted $event): void {
            app(RefreshFinalGrade::class)($event->enrollment->course, $event->enrollment->user);
        });
    }
}
