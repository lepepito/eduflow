<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { RefreshCw } from '@lucide/vue';
import { computed } from 'vue';
import ColumnChart from '@/components/charts/ColumnChart.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Statement from '@/components/questions/Statement.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import StatTile from '@/components/StatTile.vue';
import StatusTag from '@/components/StatusTag.vue';
import type { CourseHeader } from '@/components/teach/CourseShell.vue';
import { displayFormats } from '@/lib/displayFormats';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatDateTime, formatNumber, formatScore } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import teach from '@/routes/teach';
import type { EvaluationStats, SimilarityFlag } from '@/types';

const props = defineProps<{
    course: CourseHeader;
    evaluation: { id: number; title: string; kind: string; pass_score: number };
    stats: EvaluationStats | null;
    waiting: number;
    flags: SimilarityFlag[];
    attempts: {
        id: number;
        number: number;
        score: number | null;
        status: string;
        submitted_at: string | null;
        learner: string;
    }[];
}>();
const analyze = useForm({});

const distribution = computed(() =>
    (props.stats?.distribution ?? []).map((value, index) => ({
        label: formatScore(index * 2),
        value,
        detail: t('entre :from et :to', { from: formatScore(index * 2), to: formatScore(index * 2 + 2) }),
    })),
);

/** Ce que disent les deux indices, en clair. */
function verdict(item: { difficulty: number; discrimination: number | null }) {
    if (item.discrimination !== null && item.discrimination < 0) {
        return ['red', 'À revoir : les meilleurs la ratent'] as const;
    }

    if (item.difficulty > 0.95) {
        return ['neutral', 'Trop facile pour départager'] as const;
    }

    if (item.difficulty < 0.2) {
        return ['amber', 'Très difficile'] as const;
    }

    return item.discrimination !== null && item.discrimination < 0.15
        ? (['amber', 'Départage peu'] as const)
        : (['green', 'Bonne question'] as const);
}
const methods: Record<string, string> = { shared_errors: 'Mêmes erreurs', text: 'Texte presque identique' };
</script>

<template>
    <Head :title="$t('Résultats : :title', { title: evaluation.title })" />
    <PageHeader
        :title="evaluation.title"
        :back="{
            label: $t('Évaluations : :course', { course: course.title }),
            href: teach.evaluations.index(course.slug),
        }"
    >
        <template #actions>
            <Button v-if="waiting" as-child
                ><Link :href="teach.grading.next(evaluation.id)">{{
                    $tn(waiting, 'Corriger :count copie', 'Corriger :count copies')
                }}</Link></Button
            >
            <Button
                variant="outline"
                :disabled="analyze.processing"
                @click="
                    analyze.submit(teach.evaluations.analyze({ course: course.slug, evaluation: evaluation.id }), {
                        preserveScroll: true,
                    })
                "
                ><RefreshCw :class="{ 'animate-spin': analyze.processing }" />{{ $t('Recalculer') }}</Button
            >
        </template>
    </PageHeader>

    <EmptyState
        v-if="!stats || stats.count === 0"
        :title="$t('Pas encore de copie notée')"
        :body="$t('Les statistiques se calculent quand les premières copies sont corrigées.')"
    />
    <template v-else>
        <div class="grid grid-cols-2 gap-x-8 sm:grid-cols-4">
            <StatTile
                :label="$t('Moyenne')"
                :value="formatScore(stats.mean)"
                :detail="$t('sur :scale', { scale: displayFormats().scale })"
            />
            <StatTile
                :label="$t('Médiane')"
                :value="formatScore(stats.median)"
                :detail="$t('la moitié des copies fait mieux')"
            />
            <StatTile
                :label="$t('Écart type')"
                :value="formatScore(stats.deviation)"
                :detail="$t('dispersion des notes')"
            />
            <StatTile
                :label="$t('Au-dessus de :score', { score: formatScore(10) })"
                :value="`${stats.pass_rate} %`"
                :detail="tn(stats.count, 'de :count copie notée', 'des :count copies notées')"
            />
        </div>

        <ColumnChart
            class="mt-10 max-w-3xl"
            :title="$t('Répartition des notes')"
            :value-label="$t('Nombre de copies par tranche de notes')"
            :data="distribution"
            :threshold="{
                index: evaluation.pass_score / 2,
                label: $t('Seuil : :score', { score: formatScore(evaluation.pass_score) }),
            }"
        />

        <section v-if="flags.length" class="mt-14">
            <SectionTitle
                :title="$t('Copies à comparer')"
                :description="
                    $t('Des ressemblances inhabituelles. C\'est un indice pour le jury, pas une preuve de fraude.')
                "
            />
            <ul class="border-t border-rule-strong">
                <li
                    v-for="flag in flags"
                    :key="flag.id"
                    class="flex flex-wrap items-center gap-x-6 gap-y-1 border-b py-3"
                >
                    <span class="font-mono font-semibold" dir="ltr">{{ flag.copies.join(' + ') }}</span>
                    <span class="min-w-0 flex-1 text-ink-soft">{{
                        $join(
                            $t(methods[flag.method] ?? flag.method),
                            flag.details?.shared &&
                                $tn(
                                    flag.details.shared,
                                    ':count réponse fausse identique',
                                    ':count réponses fausses identiques',
                                ),
                        )
                    }}</span>
                    <strong class="tabular">{{ formatNumber(flag.score) }} %</strong>
                </li>
            </ul>
        </section>

        <section class="mt-14">
            <SectionTitle
                :title="$t('Qualité des questions')"
                :description="
                    $t(
                        'La discrimination dit si une question sépare ceux qui savent de ceux qui ne savent pas. Elle va de -1 à 1, et devient bonne à partir de 0,3.',
                    )
                "
            />
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-2xl">
                    <thead class="border-b border-rule-strong text-sm text-ink-soft">
                        <tr>
                            <th class="py-2 text-start font-medium">{{ $t('Question') }}</th>
                            <th class="w-44 py-2 text-start font-medium">{{ $t('Réussite') }}</th>
                            <th class="w-32 py-2 text-end font-medium">{{ $t('Discrimination') }}</th>
                            <th class="w-60 py-2 ps-6 text-start font-medium">{{ $t('Lecture') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in stats.items" :key="item.question_id" class="border-b align-top">
                            <td class="py-3 pe-6">
                                <Statement
                                    v-if="item.statement"
                                    :text="item.statement"
                                    class="line-clamp-2 text-sm"
                                /><span class="text-sm text-ink-soft">{{
                                    $join(item.theme, $tn(item.count, ':count copie', ':count copies'))
                                }}</span>
                            </td>
                            <td class="py-3">
                                <span class="flex items-center gap-2"
                                    ><Progress :value="item.difficulty * 100" :label="$t('Réussite')" /><span
                                        class="w-11 shrink-0 text-end text-sm tabular"
                                        >{{ Math.round(item.difficulty * 100) }} %</span
                                    ></span
                                >
                            </td>
                            <td class="py-3 text-end tabular">
                                {{ item.discrimination === null ? '–' : formatNumber(item.discrimination, 2) }}
                            </td>
                            <td class="py-3 ps-6">
                                <StatusTag :tone="verdict(item)[0]">{{ $t(verdict(item)[1]) }}</StatusTag>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </template>

    <section v-if="attempts.length" class="mt-14">
        <SectionTitle :title="$t('Derniers essais')" />
        <ul class="border-t border-rule-strong">
            <li v-for="attempt in attempts" :key="attempt.id" class="flex items-center gap-4 border-b py-2.5">
                <span class="min-w-0 flex-1"
                    >{{ attempt.learner
                    }}<span class="ms-3 text-sm text-ink-soft">{{
                        $join($t('essai :n', { n: attempt.number }), formatDateTime(attempt.submitted_at))
                    }}</span></span
                ><ScoreMark :value="attempt.score" :pass="evaluation.pass_score" />
            </li>
        </ul>
    </section>
</template>
