<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import EvaluationRow from '@/components/learn/EvaluationRow.vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import type { EvaluationState, LearnerEvaluation } from '@/types';

const props = defineProps<{ evaluations: LearnerEvaluation[] }>();
const pick = (...states: EvaluationState[]) =>
    props.evaluations.filter((evaluation) => states.includes(evaluation.state));
const groups = computed(() =>
    [
        { title: 'À passer maintenant', items: pick('in_progress', 'open') },
        { title: 'À venir', items: pick('upcoming', 'locked') },
        { title: 'Terminées', items: pick('awaiting', 'graded', 'missed') },
    ].filter((group) => group.items.length > 0),
);
</script>

<template>
    <Head :title="$t('Évaluations')" />
    <PageHeader :title="$t('Évaluations')" />
    <EmptyState
        v-if="groups.length === 0"
        :title="$t('Aucune évaluation pour l\'instant')"
        :body="$t('Les quiz, devoirs et examens de vos cours apparaîtront ici.')"
    />
    <section v-for="group in groups" :key="group.title" class="mb-12 max-w-4xl">
        <SectionTitle :title="$t(group.title)" />
        <ul class="border-t border-rule-strong">
            <EvaluationRow v-for="evaluation in group.items" :key="evaluation.id" :evaluation="evaluation" />
        </ul>
    </section>
</template>
