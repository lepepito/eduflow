<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import CopyRow from '@/components/CopyRow.vue';
import type { AdviceItem } from '@/components/learn/Advice.vue';
import Advice from '@/components/learn/Advice.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuestionReview from '@/components/questions/QuestionReview.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatNumber, formatScore } from '@/lib/format';
import exam from '@/routes/exam';
import learn from '@/routes/learn';
import type { EvaluationSummary, GradedQuestion } from '@/types';

const props = defineProps<{
    evaluation: EvaluationSummary & { pass_score: number };
    attempt: {
        id: number;
        number: number;
        started_at: string;
        submitted_at: string;
        submitted_by: 'candidate' | 'timer' | 'proctor' | null;
        score: number | null;
    };
    questions: GradedQuestion[] | null;
    advice: AdviceItem[];
    lesson_key: string | null;
    can_retry: boolean;
}>();

const isPassed = computed(() => props.attempt.score !== null && props.attempt.score >= props.evaluation.pass_score);
const submittedBy = {
    candidate: 'Remise par vous',
    timer: 'Remise à la fin du temps',
    proctor: 'Remise par le surveillant',
};
const tone = (question: GradedQuestion) =>
    question.score === null ? 'text-ink-soft' : question.score >= question.points ? 'text-pen-green' : 'text-pen-red';
</script>

<template>
    <Head :title="evaluation.title" />
    <PageHeader
        :title="evaluation.title"
        :back="
            lesson_key
                ? {
                      label: $t('Retour à la leçon'),
                      href: learn.lessons.show({ course: evaluation.course.slug, key: lesson_key }),
                  }
                : { label: evaluation.course.title, href: learn.courses.show(evaluation.course.slug) }
        "
    >
        <template #meta>
            <p class="mt-1 text-ink-soft">
                {{ $join($t(submittedBy[attempt.submitted_by ?? 'candidate']), formatDateTime(attempt.submitted_at)) }}
            </p>
        </template>
        <template v-if="can_retry" #actions
            ><Button @click="router.post(exam.start.url(evaluation.id))">{{ $t('Refaire le quiz') }}</Button></template
        >
    </PageHeader>

    <section v-if="!questions" class="border border-rule-strong p-6 sm:p-8">
        <h2 class="text-xl font-bold">{{ $t('Copie remise') }}</h2>
        <p class="mt-2 max-w-[60ch]">
            {{
                $t(
                    'Toutes vos réponses sont enregistrées. Vous recevrez une notification quand la note sera publiée, et vous pourrez alors relire votre copie corrigée.',
                )
            }}
        </p>
        <Button class="mt-5" variant="outline" as-child
            ><Link :href="learn.evaluations.index()">{{ $t('Retour aux évaluations') }}</Link></Button
        >
    </section>

    <section v-if="advice.length" class="mb-10 max-w-2xl">
        <SectionTitle
            :title="$t('À revoir avant de continuer')"
            :description="$t('Ces leçons expliquent les questions où vous avez perdu le plus de points.')"
        />
        <Advice :items="advice" :course="evaluation.course.slug" />
    </section>
    <div v-if="questions" class="border border-rule-strong">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-rule-strong px-5 py-5 sm:px-7">
            <p class="max-w-[50ch] text-lg">
                {{
                    isPassed
                        ? $t('Réussi. Le seuil était de :score/20.', { score: formatScore(evaluation.pass_score) })
                        : $t("Le seuil de :score/20 n'est pas atteint.", { score: formatScore(evaluation.pass_score) })
                }}
            </p>
            <ScoreMark :value="attempt.score" :pass="evaluation.pass_score" size="lg" />
        </div>
        <ol>
            <li v-for="question in questions" :key="question.id">
                <CopyRow>
                    <template #margin>
                        <div class="pt-6 pb-5">
                            <p class="font-bold">{{ question.position }}</p>
                            <p class="mt-1 hand text-lg" :class="tone(question)" dir="ltr">
                                {{ question.score === null ? '–' : formatNumber(question.score, 2) }}/{{
                                    formatNumber(question.points, 2)
                                }}
                            </p>
                        </div>
                    </template>
                    <div class="border-b pt-6 pb-6">
                        <QuestionReview :question="question" />
                        <p v-if="question.explanation" dir="auto" class="mt-3 text-pen-green">
                            {{ question.explanation }}
                        </p>
                        <p
                            v-for="comment in question.comments"
                            :key="comment"
                            dir="auto"
                            class="mt-3 hand text-pen-red"
                        >
                            {{ comment }}
                        </p>
                    </div>
                </CopyRow>
            </li>
        </ol>
    </div>
</template>
