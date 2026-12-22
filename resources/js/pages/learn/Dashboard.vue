<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
import EnrollmentTile from '@/components/learn/EnrollmentTile.vue';
import EvaluationRow from '@/components/learn/EvaluationRow.vue';
import LiveRow from '@/components/learn/LiveRow.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import TodayLine from '@/components/TodayLine.vue';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatClock, formatRelative } from '@/lib/format';
import type { LiveSummary } from '@/live/types';
import { index as catalog } from '@/routes/catalog';
import learn from '@/routes/learn';
import type { CourseCard, EnrollmentCard, LearnerEvaluation, LessonType } from '@/types';

defineProps<{
    resume: {
        course: CourseCard;
        percent: number;
        lesson: { key: string; title: string; type: LessonType; duration_min: number };
        video_position_s: number | null;
    } | null;
    enrollments: EnrollmentCard[];
    evaluations: LearnerEvaluation[];
    live: LiveSummary[];
    grades: { id: number; label: string; course: string; value: number }[];
    announcements: {
        id: number;
        title: string;
        body: string;
        author: string;
        course: string | null;
        created_at: string;
    }[];
}>();
</script>

<template>
    <Head :title="$t('Accueil')" />
    <TodayLine />

    <EmptyState
        v-if="enrollments.length === 0"
        class="mt-8"
        :title="$t('Vous ne suivez encore aucun cours')"
        :body="$t('Choisissez-en un dans le catalogue, ou entrez le code d\'accès donné par votre formateur.')"
    >
        <Button as-child><Link :href="catalog()">{{ $t('Voir le catalogue') }}</Link></Button>
        <Button variant="outline" as-child><Link :href="learn.courses.index()">{{ $t("J'ai un code") }}</Link></Button>
    </EmptyState>

    <section
        v-if="resume"
        class="mt-6 grid grid-cols-1 items-center gap-x-8 gap-y-5 border border-rule-strong p-5 sm:grid-cols-[8.5rem_minmax(0,1fr)] sm:p-7"
    >
        <CourseCover
            :title="resume.course.title"
            :code="resume.course.code"
            :cover="resume.course.cover"
            class="max-w-34"
        />
        <div>
            <p class="text-ink-soft">{{ resume.course.title }}</p>
            <h1 class="mt-1 text-2xl leading-tight font-bold sm:text-3xl">{{ resume.lesson.title }}</h1>
            <div class="mt-4 flex max-w-md items-center gap-3">
                <Progress :value="resume.percent" />
                <span class="shrink-0 text-sm text-ink-soft tabular">{{ resume.percent }} %</span>
            </div>
            <Button size="lg" class="mt-5" as-child>
                <Link :href="learn.lessons.show({ course: resume.course.slug, key: resume.lesson.key })">
                    {{
                        resume.video_position_s
                            ? $t('Reprendre à :time', { time: formatClock(resume.video_position_s) })
                            : $t('Continuer')
                    }}
                </Link>
            </Button>
        </div>
    </section>

    <div class="mt-12 grid grid-cols-1 gap-x-12 gap-y-12 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <div v-if="live.length || evaluations.length" class="space-y-12">
            <section v-if="live.length">
                <SectionTitle :title="$t('Classes en direct')" />
                <ul class="border-t border-rule-strong">
                    <LiveRow v-for="item in live" :key="item.id" :session="item" />
                </ul>
            </section>
            <section v-if="evaluations.length">
                <SectionTitle :title="$t('Prochaines épreuves')">
                    <Link
                        :href="learn.evaluations.index()"
                        class="text-sm text-pen-blue underline underline-offset-4"
                        >{{ $t('Toutes les évaluations') }}</Link
                    >
                </SectionTitle>
                <ul class="border-t border-rule-strong">
                    <EvaluationRow v-for="evaluation in evaluations" :key="evaluation.id" :evaluation="evaluation" />
                </ul>
            </section>
        </div>

        <section v-if="grades.length">
            <SectionTitle :title="$t('Dernières notes')">
                <Link :href="learn.grades()" class="text-sm text-pen-blue underline underline-offset-4">{{
                    $t('Toutes les notes')
                }}</Link>
            </SectionTitle>
            <ul class="border-t border-rule-strong">
                <li
                    v-for="grade in grades"
                    :key="grade.id"
                    class="flex items-center justify-between gap-4 border-b py-3"
                >
                    <span class="min-w-0"
                        ><span class="block font-medium">{{ grade.label }}</span
                        ><span class="block text-sm text-ink-soft">{{ grade.course }}</span></span
                    >
                    <ScoreMark :value="grade.value" />
                </li>
            </ul>
        </section>
    </div>

    <section v-if="enrollments.length" class="mt-14">
        <SectionTitle :title="$t('Mes cours')">
            <Link :href="learn.courses.index()" class="text-sm text-pen-blue underline underline-offset-4">{{
                $t('Tous mes cours')
            }}</Link>
        </SectionTitle>
        <div class="grid grid-cols-2 gap-x-6 gap-y-8 sm:grid-cols-3 lg:grid-cols-5">
            <EnrollmentTile
                v-for="enrollment in enrollments.slice(0, 5)"
                :key="enrollment.course.slug"
                :enrollment="enrollment"
            />
        </div>
    </section>

    <section v-if="announcements.length" class="mt-14">
        <SectionTitle :title="$t('Annonces')" />
        <ul class="grid grid-cols-1 border-t border-rule-strong md:grid-cols-2 md:gap-x-12">
            <li v-for="announcement in announcements" :key="announcement.id" class="border-b py-4">
                <h3 class="font-bold">{{ announcement.title }}</h3>
                <p dir="auto" class="mt-1 whitespace-pre-line">{{ announcement.body }}</p>
                <p class="mt-1.5 text-sm text-ink-soft">
                    {{ $join(announcement.author, announcement.course, formatRelative(announcement.created_at)) }}
                </p>
            </li>
        </ul>
    </section>
</template>
