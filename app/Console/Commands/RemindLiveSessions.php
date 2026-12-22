<?php

namespace App\Console\Commands;

use App\Domain\Identity\Notifications\AppNotice;
use App\Domain\Live\Models\LiveSession;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Rappelle une classe un quart d'heure avant son début (D2). */
#[Signature('eduflow:remind-live')]
#[Description('Prévient les apprenants des classes qui commencent bientôt')]
class RemindLiveSessions extends Command
{
    public function handle(): int
    {
        LiveSession::whereNull('reminded_at')->whereNull('closed_at')
            ->whereBetween('starts_at', [now(), now()->addMinutes(15)])
            ->with('course')
            ->get()
            ->each(function (LiveSession $session): void {
                $session->update(['reminded_at' => now()]);
                Notification::send($session->expected()->get(), new AppNotice(
                    title: 'La classe « :title » commence bientôt',
                    body: 'Début : :date. Le lien est le même jusqu\'à la fin.',
                    url: route('live.show', $session),
                    icon: 'live',
                    params: ['title' => $session->title, 'date' => $session->starts_at->toIso8601String()],
                ));
            });

        return self::SUCCESS;
    }
}
