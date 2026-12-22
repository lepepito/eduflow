<?php

namespace App\Http\Presenters;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Assessment\Models\Incident;
use App\Domain\Assessment\Models\RoomMessage;

/** Photographie d'une salle d'examen : sert au chargement de la page et à l'actualisation régulière. */
final class RoomPresenter
{
    /** @return array<string, mixed> */
    public static function state(ExamRoom $room): array
    {
        $attempts = $room->attempts()
            ->with(['user:id,name,registration_number', 'user.accommodation', 'incidents'])
            ->withCount(['questions', 'answers as answered' => fn ($q) => $q->whereNotNull('value')->where('value', '!=', 'null')])
            ->orderBy('seat')
            ->get();

        return [
            'server_now' => now()->format('Y-m-d\TH:i:s.vP'),
            'heartbeat_s' => config()->integer('eduflow.exam_heartbeat_s'),
            'offline_after_s' => Attempt::offlineAfterSeconds(),
            'attempts' => $attempts->map(fn (Attempt $attempt) => [
                ...$attempt->only('id', 'seat', 'status', 'started_at', 'deadline_at', 'submitted_at', 'submitted_by', 'last_seen_at', 'answered'),
                'total' => $attempt->questions_count,
                'name' => $attempt->user->name,
                'registration_number' => $attempt->user->registration_number,
                'extra_time_percent' => $attempt->user->extraTimePercent(),
                'incidents' => $attempt->incidents->sortByDesc('id')->values()->map(fn (Incident $incident) => [
                    ...$incident->only('id', 'type', 'details', 'created_at'),
                    'label' => $incident->type->label(),
                ]),
            ]),
            'messages' => $room->messages()->limit(20)->get()->map(fn (RoomMessage $m) => $m->only('id', 'body', 'created_at')),
        ];
    }

    /** @return array<string, mixed> */
    public static function summary(ExamRoom $room): array
    {
        $evaluation = $room->evaluation;

        return [
            ...$room->only('id', 'name', 'capacity'),
            'evaluation' => $evaluation->only('title', 'opens_at', 'closes_at', 'duration_min'),
            'course' => $evaluation->course->only('title', 'cover'),
            'window' => $evaluation->window(),
            'started' => $room->attempts_count ?? $room->attempts()->count(),
            'open' => $room->open_count ?? $room->attempts()->where('status', AttemptStatus::InProgress)->count(),
            'incidents' => $room->incidents_count ?? 0,
        ];
    }
}
