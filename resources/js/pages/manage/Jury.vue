<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusTag from '@/components/StatusTag.vue';
import manage from '@/routes/manage';

type Counts = { draft: number; validated: number; published: number };
defineProps<{
    courses: {
        title: string;
        slug: string;
        cover: string;
        evaluations: ({
            id: number;
            title: string;
            closes_at: string | null;
            waiting: number;
            composing: number;
        } & Counts)[];
        final: Counts;
    }[];
}>();
</script>

<template>
    <Head :title="$t('Jury')" />
    <PageHeader
        :title="$t('Jury')"
        :description="
            $t(
                'Une note passe par trois états : proposée par les correcteurs, validée par le jury, puis publiée. Une fois publiée, elle ne change que par rectification motivée.',
            )
        "
    />
    <EmptyState v-if="courses.length === 0" :title="$t('Aucune note à examiner')" />

    <section v-for="course in courses" :key="course.slug" class="mb-10">
        <h2 class="flex items-center gap-3 border-b border-rule-strong pb-3 text-lg font-bold">
            <CourseCover :title="course.title" :cover="course.cover" size="sm" />{{ course.title }}
        </h2>
        <ul>
            <li
                v-for="row in [
                    ...course.evaluations,
                    { ...course.final, id: null, title: $t('Note finale du cours'), waiting: 0, composing: 0 },
                ]"
                :key="row.id ?? 'final'"
                class="group relative flex flex-wrap items-center gap-x-4 gap-y-1.5 border-b py-3"
            >
                <Link
                    :href="
                        manage.jury.show(
                            row.id === null ? { course: course.slug } : { course: course.slug, evaluation: row.id },
                        )
                    "
                    class="min-w-0 flex-1 basis-60 group-hover:text-pen-blue after:absolute after:inset-0"
                    :class="row.id === null ? 'font-bold' : 'font-medium'"
                    >{{ row.title }}</Link
                >
                <StatusTag v-if="row.composing" tone="neutral">{{
                    $tn(row.composing, ':count copie en cours', ':count copies en cours')
                }}</StatusTag>
                <StatusTag v-if="row.waiting" tone="amber">{{
                    $tn(row.waiting, ':count à corriger', ':count à corriger')
                }}</StatusTag>
                <StatusTag v-if="row.draft" tone="blue">{{
                    $tn(row.draft, ':count à valider', ':count à valider')
                }}</StatusTag>
                <StatusTag v-if="row.validated" tone="blue">{{
                    $tn(row.validated, ':count à publier', ':count à publier')
                }}</StatusTag>
                <StatusTag v-if="row.published" tone="green">{{
                    $tn(row.published, ':count publiée', ':count publiées')
                }}</StatusTag>
                <span
                    v-if="!row.composing && !row.waiting && !row.draft && !row.validated && !row.published"
                    class="text-sm text-ink-soft"
                    >{{ $t('Aucune note') }}</span
                >
            </li>
        </ul>
    </section>
</template>
