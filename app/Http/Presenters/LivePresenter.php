<?php

namespace App\Http\Presenters;

use App\Domain\Live\Models\LiveSession;
use App\Models\User;
use Illuminate\Support\Collection;

/** Formes d'une classe en direct envoyées aux pages. */
final class LivePresenter
{
    /** @return array<string, mixed> */
    public static function summary(LiveSession $session): array
    {
        return [
            ...$session->only('id', 'title', 'starts_at', 'duration_min', 'is_recorded', 'opened_at', 'closed_at'),
            'state' => $session->state(),
            'course' => $session->course->only('title', 'slug', 'cover'),
            'group' => $session->group?->name,
            'host' => $session->host->name,
            'has_recording' => $session->recording_id !== null,
        ];
    }

    /**
     * Les classes en cours et à venir d'un apprenant, puis les enregistrements d'un cours s'il est donné.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function forLearner(User $learner, ?int $courseId = null): Collection
    {
        return LiveSession::forLearner($learner)
            ->when($courseId !== null, fn ($q) => $q->where('course_id', $courseId))
            ->where(fn ($q) => $q
                ->where(fn ($open) => $open->whereNull('closed_at')->where('starts_at', '>', now()->subHours(8)))
                ->when($courseId !== null, fn ($w) => $w->orWhereNotNull('recording_id')))
            ->with('course:id,title,slug,cover', 'group:id,name', 'host:id,name')
            ->orderBy('starts_at')
            ->get()
            ->reject(fn (LiveSession $session) => $session->state() === 'missed')
            ->map(self::summary(...))
            ->values();
    }
}
