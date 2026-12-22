<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Lot de réponses envoyé toutes les 10 secondes, à chaque changement, ou après une coupure (C4). */
class SaveAnswersRequest extends FormRequest
{
    /** Une réponse rédigée de vingt pages tient dans cette limite. */
    private const MAX_BYTES = 100_000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'answers' => ['present', 'array', 'max:200'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.seq' => ['required', 'integer', 'min:1'],
            'answers.*.client_at' => ['nullable', 'date'],
            'answers.*.value' => ['nullable', 'array', 'max:50', function (string $attribute, mixed $value, Closure $fail): void {
                if (strlen((string) json_encode($value)) > self::MAX_BYTES) {
                    $fail(__('Cette réponse est trop longue.'));
                }
            }],
            'offline' => ['boolean'],
            'last_message_id' => ['nullable', 'integer'],
        ];
    }

    public function lastMessageId(): ?int
    {
        return $this->filled('last_message_id') ? $this->integer('last_message_id') : null;
    }

    /** @return list<array{question_id: int, value: mixed, seq: int, client_at: string|null}> */
    public function answers(): array
    {
        return array_map(fn (array $answer) => [
            'question_id' => (int) $answer['question_id'],
            'value' => $answer['value'] ?? null,
            'seq' => (int) $answer['seq'],
            'client_at' => $answer['client_at'] ?? null,
        ], array_values($this->input('answers', [])));
    }
}
