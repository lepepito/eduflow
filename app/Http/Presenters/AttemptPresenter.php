<?php

namespace App\Http\Presenters;

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\RoomMessage;

/** L'état d'une copie en cours, tel que le reçoivent la page d'examen et l'API. */
final class AttemptPresenter
{
    /**
     * Tout ce qu'il faut pour reprendre exactement après une coupure (C4).
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Attempt $attempt): array
    {
        return [
            ...self::clock($attempt),
            'answers' => $attempt->answers()->get()->map->only('question_id', 'value', 'seq'),
            'messages' => self::messagesAfter($attempt, 0),
        ];
    }

    /**
     * Le navigateur ne compte jamais avec sa propre horloge : il part de celle-ci (C3).
     *
     * @return array<string, mixed>
     */
    public static function clock(Attempt $attempt): array
    {
        return [
            'status' => $attempt->status,
            'server_now' => now()->format('Y-m-d\TH:i:s.vP'),
            'deadline_at' => $attempt->deadline_at,
        ];
    }

    /** @return array<int, mixed> */
    public static function messagesAfter(Attempt $attempt, int $lastId): array
    {
        return $attempt->room_id === null ? [] : RoomMessage::where('room_id', $attempt->room_id)
            ->where('id', '>', $lastId)
            ->where('created_at', '>=', $attempt->started_at)
            ->orderBy('id')
            ->get(['id', 'body', 'created_at'])
            ->toArray();
    }
}
