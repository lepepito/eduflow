<script setup lang="ts">
import { Check, Paperclip, X } from '@lucide/vue';
import { computed } from 'vue';
import Statement from '@/components/questions/Statement.vue';
import { normalizeAnswer } from '@/lib/statement';
import type { AnswerValue, GradedQuestion, Question } from '@/types';

/** Réponse donnée et corrigé, côte à côte. Sans corrigé, montre seulement la réponse. */
const props = defineProps<{
    question: Question & { answer?: AnswerValue; solution?: GradedQuestion['solution'] };
    fileUrl?: string | null;
}>();

const answer = computed(() => props.question.answer ?? null);
const solution = computed(() => props.question.solution ?? null);

const choices = computed(() => {
    if (props.question.type === 'true_false') {
        return [true, false].map((value) => ({
            id: String(value),
            text: value ? 'Vrai' : 'Faux',
            isChosen: answer.value?.value === value,
            isRight: solution.value?.value === value,
        }));
    }

    return (props.question.options?.choices ?? []).map((choice) => ({
        ...choice,
        isChosen: answer.value?.choice === choice.id || (answer.value?.choices?.includes(choice.id) ?? false),
        isRight: solution.value?.choice === choice.id || (solution.value?.choices?.includes(choice.id) ?? false),
    }));
});

const accepted = (blank: string) => solution.value?.blanks?.[blank] ?? [];
const isBlankRight = (blank: string) =>
    accepted(blank).some((text) => normalizeAnswer(text) === normalizeAnswer(answer.value?.blanks?.[blank] ?? ''));
const rightText = (id: string | undefined) =>
    props.question.options?.right?.find((option) => option.id === id)?.text ?? '';
</script>

<template>
    <div>
        <Statement
            :text="question.statement"
            class="font-medium"
            :class="question.type === 'cloze' ? 'leading-loose' : 'pb-2'"
        >
            <template #blank="{ id }">
                <span class="mx-1 inline-flex items-baseline gap-2 font-normal">
                    <span
                        class="border-b-2 px-1"
                        :class="
                            !solution
                                ? 'border-ink-soft'
                                : isBlankRight(id)
                                  ? 'border-pen-green text-pen-green'
                                  : 'border-pen-red text-pen-red line-through'
                        "
                        >{{ answer?.blanks?.[id] || '…' }}</span
                    >
                    <span v-if="solution && !isBlankRight(id)" class="hand text-pen-green">{{ accepted(id)[0] }}</span>
                </span>
            </template>
        </Statement>

        <ul v-if="['single', 'multiple', 'true_false'].includes(question.type)">
            <li
                v-for="choice in choices"
                :key="choice.id"
                class="-mx-2 flex items-start gap-2.5 rounded-sm px-2 py-1"
                :class="{ marker: choice.isChosen }"
            >
                <span class="mt-1 size-4 shrink-0">
                    <Check
                        v-if="solution && choice.isRight"
                        class="size-4 stroke-3 text-pen-green"
                        role="img"
                        :aria-label="$t('Bonne réponse')"
                    />
                    <X
                        v-else-if="solution && choice.isChosen"
                        class="size-4 stroke-3 text-pen-red"
                        role="img"
                        :aria-label="$t('Mauvaise réponse')"
                    />
                </span>
                <Statement :text="$t(choice.text)" class="min-w-0 flex-1" />
                <span v-if="choice.isChosen" class="sr-only">{{ $t('Réponse choisie') }}</span>
            </li>
        </ul>

        <dl v-else-if="question.type === 'matching'">
            <div
                v-for="left in question.options?.left"
                :key="left.id"
                class="grid grid-cols-1 gap-x-4 border-t py-1.5 sm:grid-cols-2"
            >
                <dt>{{ left.text }}</dt>
                <dd>
                    <span
                        :class="
                            !solution
                                ? ''
                                : answer?.pairs?.[left.id] === solution.pairs?.[left.id]
                                  ? 'text-pen-green'
                                  : 'text-pen-red line-through'
                        "
                        >{{ rightText(answer?.pairs?.[left.id]) || '…' }}</span
                    >
                    <span
                        v-if="solution && answer?.pairs?.[left.id] !== solution.pairs?.[left.id]"
                        class="ms-3 hand text-pen-green"
                        >{{ rightText(solution.pairs?.[left.id]) }}</span
                    >
                </dd>
            </div>
        </dl>

        <p
            v-else-if="question.type === 'open'"
            class="mt-1 min-h-16 border border-rule-strong seyes-faint px-3 leading-8 [overflow-wrap:anywhere] whitespace-pre-wrap [--cell:2rem]"
        >
            {{ answer?.text || $t('Pas de réponse') }}
        </p>
        <pre
            v-else-if="question.type === 'code'"
            tabindex="0"
            class="mt-1 overflow-x-auto border border-rule-strong bg-tint px-3 py-2 font-mono text-[0.9375rem] leading-6"
            dir="ltr"
            >{{ answer?.code || $t('Pas de réponse') }}</pre>
        <p
            v-else-if="question.type === 'file'"
            class="mt-1 flex items-center gap-2 border border-dashed border-rule-strong p-3"
        >
            <Paperclip class="size-4 text-pen-blue" aria-hidden="true" />
            <a v-if="fileUrl" :href="fileUrl" target="_blank" class="text-pen-blue underline underline-offset-4">{{
                answer?.name
            }}</a>
            <span v-else>{{ answer?.name ?? $t('Pas de fichier') }}</span>
        </p>
    </div>
</template>
