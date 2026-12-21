<?php

namespace App\Http\Requests;

use App\Domain\Assessment\Enums\QuestionType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Une question des huit types (C1). Le corrigé est vérifié contre les options avant d'être chiffré. */
class SaveQuestionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = QuestionType::tryFrom((string) $this->input('type'));
        $isManual = $type !== null && ! $type->isAutoGraded();

        return [
            'type' => ['required', Rule::enum(QuestionType::class)],
            'theme' => ['required', 'string', 'max:100'],
            'difficulty' => ['required', 'integer', 'between:1,3'],
            'weight' => ['required', 'integer', 'between:1,10'],
            'points' => [Rule::requiredIf(! $isManual), 'nullable', 'numeric', 'min:0.25', 'max:100'],
            'statement' => ['required', 'string', 'max:10000'],
            'explanation' => ['nullable', 'string', 'max:5000'],
            'options' => ['nullable', 'array'],
            'options.choices' => ['array', 'min:2', 'max:10', Rule::requiredIf(in_array($type, [QuestionType::Single, QuestionType::Multiple], true))],
            'options.left' => ['array', 'min:2', 'max:10', Rule::requiredIf($type === QuestionType::Matching)],
            'options.right' => ['array', 'min:2', 'max:12', Rule::requiredIf($type === QuestionType::Matching)],
            'options.*.*.id' => ['required', 'string', 'max:20'],
            'options.*.*.text' => ['required', 'string', 'max:1000'],
            'options.language' => ['nullable', 'string', 'max:30'],
            'options.starter' => ['nullable', 'string', 'max:5000'],
            'solution' => [Rule::requiredIf(! $isManual && $type !== null), 'nullable', 'array'],
            // Une question corrigée à la main a un barème détaillé : ses points font la note de la question (C7).
            'rubric' => [Rule::requiredIf($isManual), 'nullable', 'array', 'max:10'],
            'rubric.*.label' => ['required', 'string', 'max:200'],
            'rubric.*.points' => ['required', 'numeric', 'min:0.25', 'max:100'],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && ($problem = $this->problem()) !== null) {
                $validator->errors()->add('solution', $problem);
            }
        }];
    }

    private function problem(): ?string
    {
        $solution = $this->input('solution', []);
        $ids = fn (string $group) => array_column($this->input("options.{$group}", []), 'id');

        return match (QuestionType::from($this->input('type'))) {
            QuestionType::Single => in_array($solution['choice'] ?? null, $ids('choices'), true) ? null : __('Cochez la bonne réponse.'),
            QuestionType::Multiple => ($solution['choices'] ?? []) !== [] && array_diff($solution['choices'], $ids('choices')) === [] ? null : __('Cochez au moins une bonne réponse.'),
            QuestionType::TrueFalse => is_bool($solution['value'] ?? null) ? null : __('Dites si l\'affirmation est vraie ou fausse.'),
            QuestionType::Cloze => $this->clozeProblem($solution['blanks'] ?? []),
            QuestionType::Matching => array_diff($ids('left'), array_keys($solution['pairs'] ?? [])) === [] && array_diff($solution['pairs'] ?? [], $ids('right')) === [] ? null : __('Associez chaque élément de gauche.'),
            default => null,
        };
    }

    /** @param array<string, mixed> $blanks */
    private function clozeProblem(array $blanks): ?string
    {
        preg_match_all('/\[\[(\w+)\]\]/', (string) $this->input('statement'), $matches);

        if ($matches[1] === []) {
            return __('Écrivez [[1]] dans l\'énoncé, à la place du mot à trouver.');
        }

        foreach ($matches[1] as $blank) {
            if (array_filter((array) ($blanks[$blank] ?? []), fn ($text) => is_string($text) && trim($text) !== '') === []) {
                return __('Donnez au moins une réponse acceptée pour le trou :n.', ['n' => $blank]);
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function question(): array
    {
        $data = $this->validated();
        $type = QuestionType::from($data['type']);

        return [
            ...$data,
            'options' => $data['options'] ?? null,
            'solution' => $type->isAutoGraded() ? $data['solution'] : null,
            'rubric' => $type->isAutoGraded() ? null : $data['rubric'],
            'points' => $type->isAutoGraded() ? $data['points'] : array_sum(array_column($data['rubric'], 'points')),
        ];
    }
}
