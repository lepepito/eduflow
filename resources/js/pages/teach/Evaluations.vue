<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import StatusTag from '@/components/StatusTag.vue';
import type { CourseHeader } from '@/components/teach/CourseShell.vue';
import CourseShell from '@/components/teach/CourseShell.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatDateTime, formatDuration } from '@/lib/format';
import teach from '@/routes/teach';

defineProps<{
    course: CourseHeader;
    evaluations: {
        id: number;
        title: string;
        kind: 'quiz' | 'assignment' | 'exam';
        status: 'draft' | 'ready';
        opens_at: string | null;
        closes_at: string | null;
        duration_min: number | null;
        questions: number;
        submitted: number;
        graded: number;
        mean: number | null;
    }[];
}>();
const kinds = { quiz: 'Quiz', assignment: 'Devoir', exam: 'Examen' };
</script>

<template>
    <Head :title="$t('Évaluations : :course', { course: course.title })" />
    <CourseShell :course="course">
        <template v-if="course.is_mine" #actions>
            <DropdownMenu>
                <DropdownMenuTrigger as-child
                    ><Button><Plus />{{ $t('Nouvelle évaluation') }}</Button></DropdownMenuTrigger
                >
                <DropdownMenuContent align="end">
                    <DropdownMenuItem v-for="(label, kind) in kinds" :key="kind" as-child
                        ><Link :href="teach.evaluations.create(course.slug, { query: { kind } })" class="w-full">{{
                            $t(label)
                        }}</Link></DropdownMenuItem
                    >
                </DropdownMenuContent>
            </DropdownMenu>
        </template>
    </CourseShell>

    <EmptyState
        v-if="evaluations.length === 0"
        :title="$t('Aucune évaluation')"
        :body="$t('Préparez une banque de questions, puis un quiz, un devoir ou un examen qui y pioche.')"
    />
    <ul v-else class="border-t border-rule-strong">
        <li
            v-for="evaluation in evaluations"
            :key="evaluation.id"
            class="flex flex-wrap items-center gap-x-6 gap-y-2 border-b py-4"
        >
            <div class="min-w-0 flex-1 basis-64">
                <p class="flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{ evaluation.title }}</span
                    ><StatusTag v-if="evaluation.status === 'draft'">{{ $t('Brouillon') }}</StatusTag>
                </p>
                <p class="text-sm text-ink-soft">
                    {{
                        $join(
                            $t(kinds[evaluation.kind]),
                            $tn(evaluation.questions, ':count question', ':count questions'),
                            evaluation.duration_min && formatDuration(evaluation.duration_min),
                            evaluation.opens_at
                                ? formatDateTime(evaluation.opens_at)
                                : evaluation.kind === 'exam' && $t('date à fixer par le responsable'),
                        )
                    }}
                </p>
            </div>
            <span v-if="evaluation.submitted" class="text-sm text-ink-soft">{{
                $t(':graded sur :total copies notées', { graded: evaluation.graded, total: evaluation.submitted })
            }}</span>
            <span v-if="evaluation.mean !== null" class="flex items-baseline gap-2 text-sm"
                >{{ $t('Moyenne') }} <ScoreMark :value="evaluation.mean"
            /></span>
            <span class="flex gap-2">
                <Button v-if="evaluation.submitted" variant="outline" size="sm" as-child
                    ><Link :href="teach.evaluations.results({ course: course.slug, evaluation: evaluation.id })">{{
                        $t('Résultats')
                    }}</Link></Button
                >
                <Button v-if="course.is_mine" variant="ghost" size="sm" as-child
                    ><Link :href="teach.evaluations.edit({ course: course.slug, evaluation: evaluation.id })">{{
                        evaluation.submitted ? $t('Voir') : $t('Modifier')
                    }}</Link></Button
                >
            </span>
        </li>
    </ul>
</template>
