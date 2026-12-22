<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import { TabLinks } from '@/components/ui/tabs';
import { t } from '@/lib/i18n';
import { show as catalog } from '@/routes/catalog';
import forum from '@/routes/forum';
import teach from '@/routes/teach';

export type CourseHeader = {
    title: string;
    slug: string;
    code: string;
    cover: string;
    is_mine: boolean;
    is_published: boolean;
    evaluations: number;
};
const props = defineProps<{ course: CourseHeader }>();

// Le contenu et les réglages appartiennent à l'auteur ; les autres formateurs suivent leur groupe.
const tabs = computed(() => [
    ...(props.course.is_mine ? [{ label: t('Contenu'), href: teach.content.show(props.course.slug) }] : []),
    { label: t('Évaluations'), href: teach.evaluations.index(props.course.slug), count: props.course.evaluations },
    { label: t('Classes en direct'), href: teach.live.index(props.course.slug) },
    { label: t('Apprenants'), href: teach.learners.index(props.course.slug) },
    ...(props.course.is_mine ? [{ label: t('Réglages'), href: teach.courses.edit(props.course.slug) }] : []),
    { label: t('Forum'), href: forum.index(props.course.slug) },
]);
</script>

<template>
    <header class="mb-6 flex items-center gap-5">
        <CourseCover :title="course.title" :cover="course.cover" size="sm" />
        <div class="min-w-0 flex-1">
            <h1 class="text-2xl leading-tight font-bold tracking-tight">{{ course.title }}</h1>
            <p class="text-sm text-ink-soft">
                {{ course.code
                }}<template v-if="course.is_published"
                    >,
                    <Link :href="catalog(course.slug)" class="underline underline-offset-4">{{
                        $t('voir la page publique')
                    }}</Link></template
                >
            </p>
        </div>
        <slot name="actions" />
    </header>
    <TabLinks :items="tabs" class="mb-8" />
</template>
