<?php

use App\Domain\Assessment\Actions\CloseExpiredAttempts;
use Illuminate\Support\Facades\Schedule;

// Remet les copies dont le temps est écoulé, même si le navigateur du candidat est fermé (C3).
Schedule::call(fn (CloseExpiredAttempts $close) => $close())->name('close-expired-attempts')->everyMinute()->withoutOverlapping();

// Rappel un quart d'heure avant une classe en direct (D2).
Schedule::command('eduflow:remind-live')->everyMinute()->withoutOverlapping();

// Examens du lendemain et cours laissés de côté (§2).
Schedule::command('eduflow:remind-learners')->dailyAt('09:00')->timezone(config('eduflow.timezone'));

// Applique les durées de conservation (§8).
Schedule::command('eduflow:purge')->dailyAt('03:15');

// Jetons de l'API expirés depuis plus d'un jour.
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:30');
