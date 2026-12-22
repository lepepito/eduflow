<?php

namespace App\Http\Presenters;

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\RoomMessage;
use App\Domain\Assessment\Services\SavedAnswers;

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
            'heartbeat_s' => config()->integer('eduflow.exam_heartbeat_s'),
        ];
    }

    /**
     * Réponse à chaque enregistrement. Quand le WebSocket est coupé, le navigateur donne la dernière annonce
     * qu'il connaît, et reçoit ici les suivantes.
     *
     * @return array<string, mixed>
     */
    public static function saved(SavedAnswers $saved, ?int $lastMessageId): array
    {
        return [
            'saved' => $saved->confirmed,
            ...self::clock($saved->attempt),
            'messages' => $lastMessageId === null ? [] : self::messagesAfter($saved->attempt, $lastMessageId),
        ];
    }

    /** @return array<int, mixed> */
    private static function messagesAfter(Attempt $attempt, int $lastId): array
    {
        return $attempt->room_id === null ? [] : RoomMessage::where('room_id', $attempt->room_id)
            ->where('id', '>', $lastId)
            ->where('created_at', '>=', $attempt->started_at)
            ->orderBy('id')
            ->get(['id', 'body', 'created_at'])
            ->toArray();
    }
}
