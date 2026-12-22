<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import StatusTag from '@/components/StatusTag.vue';
import GradingRow from '@/components/teach/GradingRow.vue';
import TodayLine from '@/components/TodayLine.vue';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatDateTime, formatRelative } from '@/lib/format';
import teach from '@/routes/teach';
import type { CourseCard, GradingItem } from '@/types';

defineProps<{
    courses: (CourseCard & { learners: number; progress: number; is_published: boolean })[];
    grading: GradingItem[];
    upcoming: { id: number; title: string; course: string; opens_at: string | null; closes_at: string | null }[];
    sleeping: {
        id: number;
        name: string;
        course: { title: string; slug: string };
        percent: number;
        last_activity_at: string | null;
    }[];
}>();
</script>

<template>
    <Head :title="$t('Tableau de bord')" />
    <TodayLine />

    <div class="mt-8 grid grid-cols-1 gap-x-12 gap-y-12 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <section>
            <SectionTitle :title="$t('Copies à corriger')" />
            <p v-if="grading.length === 0" class="border-t border-rule-strong py-5 text-ink-soft">
                {{ $t('Aucune copie en attente. La pile est vide.') }}
            </p>
            <ul v-else class="border-t border-rule-strong">
                <GradingRow v-for="item in grading" :key="item.id" :item="item" />
            </ul>
        </section>
        <section>
            <SectionTitle :title="$t('Examens planifiés')" />
            <p v-if="upcoming.length === 0" class="border-t border-rule-strong py-5 text-ink-soft">
                {{ $t('Aucun examen à venir.') }}
            </p>
            <ul v-else class="border-t border-rule-strong">
                <li v-for="exam in upcoming" :key="exam.id" class="border-b py-3">
                    <span class="block font-medium">{{ exam.title }}</span>
                    <span class="text-sm text-ink-soft">{{
                        exam.opens_at ? formatDateTime(exam.opens_at) : $t('Date à fixer')
                    }}</span>
                </li>
            </ul>
        </section>
    </div>

    <section class="mt-14">
        <SectionTitle :title="$t('Mes cours')"
            ><Link :href="teach.courses.index()" class="text-sm text-pen-blue underline underline-offset-4">{{
                $t('Tous mes cours')
            }}</Link></SectionTitle
        >
        <EmptyState
            v-if="courses.length === 0"
            :title="$t('Vous n\'avez pas encore de cours')"
            :body="$t('Créez le premier : vous pourrez le préparer en brouillon avant de le publier.')"
        >
            <Button as-child><Link :href="teach.courses.index()">{{ $t('Créer un cours') }}</Link></Button>
        </EmptyState>
        <ul v-else class="border-t border-rule-strong">
            <li
                v-for="course in courses"
                :key="course.slug"
                class="group relative grid grid-cols-1 items-center gap-x-6 gap-y-2 border-b py-3 sm:grid-cols-[auto_minmax(0,1fr)_7rem_12rem]"
            >
                <CourseCover :title="course.title" :cover="course.cover" size="sm" class="max-sm:hidden" />
                <Link
                    :href="
                        course.owner === $page.props.auth.user?.name
                            ? teach.content.show(course.slug)
                            : teach.learners.index(course.slug)
                    "
                    class="font-medium group-hover:text-pen-blue after:absolute after:inset-0"
                    >{{ course.title }}</Link
                >
                <span class="text-sm text-ink-soft">{{
                    $tn(course.learners, ':count apprenant', ':count apprenants')
                }}</span>
                <span v-if="course.is_published && course.learners === 0" class="text-sm text-ink-soft">{{
                    $t("En attente d'inscrits")
                }}</span>
                <span v-else-if="course.is_published" class="flex items-center gap-2"
                    ><Progress :value="course.progress" :label="$t('Progression moyenne')" /><span
                        class="shrink-0 text-sm text-ink-soft tabular"
                        >{{ course.progress }} %</span
                    ></span
                >
                <StatusTag v-else class="justify-self-start">{{ $t('Brouillon') }}</StatusTag>
            </li>
        </ul>
    </section>

    <section v-if="sleeping.length" class="mt-14">
        <SectionTitle :title="$t('À relancer')" :description="$t('Sans activité depuis une semaine.')" />
        <ul class="grid grid-cols-1 border-t border-rule-strong md:grid-cols-2 md:gap-x-12">
            <li v-for="learner in sleeping" :key="learner.id" class="flex items-center gap-4 border-b py-3">
                <span class="min-w-0 flex-1">
                    <span class="block font-medium">{{ learner.name }}</span>
                    <span class="block truncate text-sm text-ink-soft">{{
                        $join(learner.course.title, `${learner.percent} %`, formatRelative(learner.last_activity_at))
                    }}</span>
                </span>
                <Button
                    variant="outline"
                    size="sm"
                    @click="
                        router.post(
                            teach.learners.nudge.url({ course: learner.course.slug, enrollment: learner.id }),
                            {},
                            { preserveScroll: true },
                        )
                    "
                    >{{ $t('Relancer') }}</Button
                >
            </li>
        </ul>
    </section>
</template>
