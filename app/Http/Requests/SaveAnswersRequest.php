<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Lot de réponses envoyé toutes les 10 secondes, à chaque changement, ou après une coupure (C4). */
class SaveAnswersRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'answers' => ['present', 'array', 'max:200'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.seq' => ['required', 'integer', 'min:1'],
            'answers.*.client_at' => ['nullable', 'date'],
            'answers.*.value' => ['nullable', 'array'],
            'offline' => ['boolean'],
            'last_message_id' => ['nullable', 'integer'],
        ];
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
