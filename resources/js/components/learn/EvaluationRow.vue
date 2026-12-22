<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import StatusTag from '@/components/StatusTag.vue';
import { formatDateTime, formatDuration } from '@/lib/format';
import { t } from '@/lib/i18n';
import learn from '@/routes/learn';
import type { LearnerEvaluation } from '@/types';

const props = defineProps<{ evaluation: LearnerEvaluation }>();

const tags = {
    in_progress: ['red', 'En cours'],
    open: ['blue', 'Ouverte'],
    upcoming: ['neutral', 'À venir'],
    locked: ['amber', 'Verrouillée'],
    awaiting: ['neutral', 'En correction'],
    graded: ['green', 'Notée'],
    missed: ['red', 'Non passée'],
} as const;
const tag = computed(() => tags[props.evaluation.state]);

const when = computed(() => {
    const { state, opens_at, closes_at } = props.evaluation;

    if (state === 'upcoming' && opens_at) {
        return t('Ouvre le :date', { date: formatDateTime(opens_at) });
    }

    return closes_at && ['open', 'locked', 'in_progress'].includes(state)
        ? t('À rendre avant le :date', { date: formatDateTime(closes_at) })
        : null;
});
</script>

<template>
    <li class="group relative flex items-center gap-4 border-b py-3">
        <CourseCover :title="evaluation.course.title" :cover="evaluation.course.cover" size="sm" />
        <div class="min-w-0 flex-1">
            <Link
                :href="
                    evaluation.state === 'graded' && evaluation.last_attempt_id
                        ? learn.attempts.show(evaluation.last_attempt_id)
                        : learn.evaluations.show(evaluation.id)
                "
                class="font-medium group-hover:text-pen-blue after:absolute after:inset-0"
                >{{ evaluation.title }}</Link
            >
            <p class="text-sm text-ink-soft">
                {{
                    $join(
                        when ?? evaluation.course.title,
                        evaluation.duration_min && formatDuration(evaluation.duration_min),
                    )
                }}
            </p>
        </div>
        <ScoreMark v-if="evaluation.score !== null" :value="evaluation.score" />
        <StatusTag v-else :tone="tag[0]">{{ $t(tag[1]) }}</StatusTag>
    </li>
</template>
