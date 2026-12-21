<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Models\Attempt;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Écrit les réponses en une seule requête idempotente (C4).
 *
 * `seq` est un compteur croissant tenu par le navigateur. La base n'écrase une réponse que si
 * le `seq` reçu est plus grand : un renvoi après coupure ou un message en retard ne peut donc
 * ni créer de doublon, ni effacer une réponse plus récente.
 */
final class AnswerStore
{
    /** @param list<array{question_id: int, value: mixed, seq: int}> $answers */
    public function save(Attempt $attempt, array $answers, CarbonInterface $at): void
    {
        if ($answers === []) {
            return;
        }

        $bindings = [];

        foreach ($answers as $answer) {
            array_push(
                $bindings,
                $attempt->id,
                $answer['question_id'],
                json_encode($answer['value'], JSON_UNESCAPED_UNICODE),
                $answer['seq'],
                $at->format('Y-m-d H:i:s.v'),
            );
        }

        $rows = implode(', ', array_fill(0, count($answers), '(?, ?, ?, ?, ?)'));

        DB::statement(
            "INSERT INTO answers (attempt_id, question_id, value, seq, saved_at) VALUES {$rows} ".$this->onConflict(),
            $bindings,
        );
    }

    private function onConflict(): string
    {
        // Les affectations s'appliquent de gauche à droite : `seq` est mis à jour en dernier.
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            ? 'ON DUPLICATE KEY UPDATE
                value = IF(VALUES(seq) > seq, VALUES(value), value),
                saved_at = IF(VALUES(seq) > seq, VALUES(saved_at), saved_at),
                seq = GREATEST(seq, VALUES(seq))'
            : 'ON CONFLICT (attempt_id, question_id) DO UPDATE SET
                value = excluded.value,
                saved_at = excluded.saved_at,
                seq = excluded.seq
                WHERE excluded.seq > answers.seq';
    }
}
