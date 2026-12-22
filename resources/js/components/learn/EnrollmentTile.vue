<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CourseCover from '@/components/CourseCover.vue';
import { Progress } from '@/components/ui/progress';
import { show } from '@/routes/catalog';
import learn from '@/routes/learn';
import type { EnrollmentCard } from '@/types';

defineProps<{ enrollment: EnrollmentCard }>();
</script>

<template>
    <article class="group relative">
        <CourseCover
            :title="enrollment.course.title"
            :code="enrollment.course.code"
            :cover="enrollment.course.cover"
            class="transition-transform duration-200 group-hover:-rotate-1"
            :class="{ 'opacity-45': enrollment.status === 'waitlisted' }"
        />
        <h3 class="mt-3 leading-snug font-bold">
            <Link
                :href="
                    enrollment.status === 'waitlisted'
                        ? show(enrollment.course.slug)
                        : learn.courses.show(enrollment.course.slug)
                "
                class="group-hover:text-pen-blue after:absolute after:inset-0"
                >{{ enrollment.course.title }}</Link
            >
        </h3>
        <p v-if="enrollment.status === 'waitlisted'" class="text-sm text-pen-amber">
            {{ $t("Liste d'attente, place :n", { n: enrollment.waitlist_position ?? '' }) }}
        </p>
        <p v-else-if="enrollment.status === 'completed'" class="text-sm font-medium text-pen-green">
            {{ $t('Terminé') }}
        </p>
        <div v-else class="mt-1.5 flex items-center gap-2">
            <Progress :value="enrollment.percent" :label="$t('Progression')" />
            <span class="shrink-0 text-sm text-ink-soft tabular">{{ enrollment.percent }} %</span>
        </div>
    </article>
</template>
