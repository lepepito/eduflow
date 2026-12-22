<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CopyRow from '@/components/CopyRow.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuestionReview from '@/components/questions/QuestionReview.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import { formatNumber } from '@/lib/format';
import teach from '@/routes/teach';
import type { AnswerValue, Question } from '@/types';

type Mark = { score: number; rubric_scores: number[] | null; comment: string | null };
type Item = Question & {
    item_id: number;
    answer: AnswerValue;
    file_url: string | null;
    rubric: { label: string; points: number }[];
    explanation: string | null;
    round: 'first' | 'second' | 'arbitration' | null;
    own: Mark | null;
    others: Mark[];
};

/** Correction d'une copie anonyme : le barème dans la marge, le commentaire à l'encre rouge. */
const props = defineProps<{
    evaluation: { id: number; title: string; double_marking: boolean; marking_gap: number };
    code: string;
    items: Item[];
    remaining: number;
    is_done: boolean;
}>();

const editable = props.items.filter((item) => item.round !== null);
const form = useForm({
    items: editable.map((item) => ({
        item_id: item.item_id,
        rubric_scores: item.rubric.map((_, index) => item.own?.rubric_scores?.[index] ?? null) as (number | null)[],
        comment: item.own?.comment ?? '',
    })),
});
const row = (item: Item) => form.items.find((entry) => entry.item_id === item.item_id);
const total = (item: Item) =>
    (row(item)?.rubric_scores ?? []).reduce<number>((sum, value) => sum + (Number(value) || 0), 0);
const isComplete = computed(() =>
    form.items.every((entry) => entry.rubric_scores.every((value) => value !== null && (value as unknown) !== '')),
);
const isEmpty = (item: Item) => item.answer === null || Object.values(item.answer).every((value) => !value);

/** Notes proposées en un clic : zéro, la moitié ou tous les points du critère. */
const steps = (max: number) => [...new Set([0, max / 2, max])];
const rounds = { first: 'Première correction', second: 'Seconde correction', arbitration: 'Arbitrage' };
</script>

<template>
    <Head :title="$t('Copie :code', { code })" />
    <PageHeader
        :title="$t('Copie :code', { code })"
        :back="{ label: $t('Corrections'), href: teach.grading.index() }"
        :description="evaluation.title"
    >
        <template #actions
            ><span class="text-ink-soft">{{
                is_done ? $t('Déjà corrigée') : $tn(remaining, ':count copie restante', ':count copies restantes')
            }}</span></template
        >
    </PageHeader>

    <form
        class="border border-rule-strong"
        @submit.prevent="form.submit(teach.grading.store({ evaluation: evaluation.id, code }))"
    >
        <CopyRow v-for="item in items" :key="item.item_id">
            <template #margin>
                <div class="py-6">
                    <p class="font-bold">{{ item.position }}</p>
                    <p v-if="row(item)" class="mt-1 hand text-lg text-pen-red" dir="ltr">
                        {{ formatNumber(total(item), 2) }}/{{ formatNumber(item.points, 2) }}
                    </p>
                </div>
            </template>
            <div class="grid grid-cols-1 gap-x-8 gap-y-5 border-b py-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
                <div class="min-w-0">
                    <QuestionReview :question="item" :file-url="item.file_url" />
                    <details v-if="item.explanation" class="mt-3">
                        <summary class="cursor-pointer text-sm text-pen-green">{{ $t('Éléments de réponse') }}</summary>
                        <p dir="auto" class="mt-1 whitespace-pre-line">{{ item.explanation }}</p>
                    </details>
                    <div v-if="item.others.length" class="mt-4 bg-pen-amber-soft px-4 py-3 text-sm">
                        <p class="font-bold">{{ $t('Les deux correcteurs sont en désaccord') }}</p>
                        <p v-for="(mark, index) in item.others" :key="index" class="mt-1">
                            {{ $t('Correcteur :n', { n: index + 1 }) }} :
                            <strong class="tabular"
                                >{{ formatNumber(mark.score, 2) }}/{{ formatNumber(item.points, 2) }}</strong
                            ><template v-if="mark.comment">. {{ mark.comment }}</template>
                        </p>
                    </div>
                </div>
                <div v-if="row(item)">
                    <StatusTag
                        v-if="evaluation.double_marking && item.round"
                        :tone="item.round === 'arbitration' ? 'red' : 'blue'"
                        class="mb-3"
                        >{{ $t(rounds[item.round]) }}</StatusTag
                    >
                    <fieldset
                        v-for="(line, index) in item.rubric"
                        :key="line.label"
                        class="border-t py-2.5 first:border-t-0 first:pt-0"
                    >
                        <legend class="float-start w-full text-sm">{{ line.label }}</legend>
                        <div class="clear-both flex items-center gap-1.5 pt-1.5">
                            <button
                                v-for="step in steps(line.points)"
                                :key="step"
                                type="button"
                                class="h-8 min-w-10 border border-rule-strong px-2 text-sm font-medium tabular hover:border-pen-red aria-pressed:border-pen-red aria-pressed:bg-pen-red-soft aria-pressed:text-pen-red"
                                :aria-pressed="row(item)!.rubric_scores[index] === step"
                                @click="row(item)!.rubric_scores[index] = step"
                            >
                                {{ formatNumber(step, 2) }}
                            </button>
                            <input
                                v-model.number="row(item)!.rubric_scores[index]"
                                type="number"
                                min="0"
                                :max="line.points"
                                step="0.25"
                                class="h-8 w-18 border border-input bg-transparent px-2 text-sm tabular"
                                :aria-label="$t('Points pour : :label', { label: line.label })"
                            />
                            <span class="text-sm text-ink-soft">/{{ formatNumber(line.points, 2) }}</span>
                        </div>
                    </fieldset>
                    <textarea
                        v-model="row(item)!.comment"
                        rows="2"
                        maxlength="2000"
                        class="mt-2 field-sizing-content min-h-16 w-full border border-rule-strong bg-transparent px-3 py-1 hand text-pen-red outline-none focus:border-pen-red"
                        :aria-label="$t('Commentaire pour le candidat')"
                        :placeholder="$t('Commentaire pour le candidat')"
                    />
                </div>
                <p v-else class="text-ink-soft">{{ $t('Rien à noter ici pour vous.') }}</p>
                <button
                    v-if="row(item) && isEmpty(item)"
                    type="button"
                    class="justify-self-start text-sm text-pen-blue underline underline-offset-4"
                    @click="row(item)!.rubric_scores = item.rubric.map(() => 0)"
                >
                    {{ $t('Copie blanche : mettre zéro') }}
                </button>
            </div>
        </CopyRow>
        <div
            class="sticky bottom-0 flex flex-wrap items-center justify-between gap-4 border-t border-rule-strong bg-paper px-5 py-4 sm:px-7"
        >
            <p class="text-sm text-ink-soft">
                {{ isComplete ? $t('Tous les critères sont notés.') : $t('Notez chaque critère pour valider.') }}
            </p>
            <Button type="submit" size="lg" :disabled="!isComplete || form.processing || editable.length === 0">{{
                remaining > 1 ? $t('Valider et passer à la suivante') : $t('Valider la correction')
            }}</Button>
        </div>
    </form>
</template>
