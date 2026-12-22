<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import CourseCover from '@/components/CourseCover.vue';
import { formatDuration, formatMoney } from '@/lib/format';
import type { CourseCard } from '@/types';

defineProps<{ course: CourseCard; href: NonNullable<InertiaLinkProps['href']> }>();
</script>

<template>
    <article class="group relative">
        <CourseCover
            :title="course.title"
            :code="course.code"
            :cover="course.cover"
            class="transition-transform duration-200 group-hover:-rotate-1"
        />
        <h3 class="mt-3 leading-snug font-bold">
            <Link :href="href" class="group-hover:text-pen-blue after:absolute after:inset-0">{{ course.title }}</Link>
        </h3>
        <p class="text-sm text-ink-soft">{{ course.owner }}</p>
        <p class="mt-1 flex items-baseline justify-between text-sm">
            <span class="text-ink-soft">{{ formatDuration(course.hours * 60) }}</span>
            <span class="font-medium">{{
                course.price_cents === 0 ? $t('Gratuit') : formatMoney(course.price_cents)
            }}</span>
        </p>
    </article>
</template>
