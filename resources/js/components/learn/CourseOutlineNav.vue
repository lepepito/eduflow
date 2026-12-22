<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, Lock } from '@lucide/vue';
import LessonIcon from '@/components/LessonIcon.vue';
import { formatDuration } from '@/lib/format';
import learn from '@/routes/learn';
import type { OutlineModule } from '@/types';

/** Sommaire d'un cours : ce qui est fait, ouvert ou verrouillé. */
defineProps<{ slug: string; modules: OutlineModule[]; current?: string; compact?: boolean }>();
</script>

<template>
    <ol>
        <li
            v-for="(module, index) in modules"
            :key="module.key"
            :class="compact ? 'pb-4' : 'border-b py-5 last:border-b-0'"
        >
            <h3 class="font-bold" :class="{ 'text-sm': compact }">{{ index + 1 }}. {{ module.title }}</h3>
            <ul class="mt-1">
                <li v-for="lesson in module.lessons" :key="lesson.key">
                    <Link
                        :href="learn.lessons.show({ course: slug, key: lesson.key })"
                        :aria-current="lesson.key === current ? 'page' : undefined"
                        class="group -mx-2 flex items-start gap-2.5 rounded-sm px-2 hover:text-pen-blue"
                        :class="[
                            compact ? 'py-1 text-sm' : 'py-1.5',
                            { 'text-ink-soft': !lesson.unlocked, 'marker font-bold': lesson.key === current },
                        ]"
                    >
                        <span class="flex h-[1.55em] items-center">
                            <Check
                                v-if="lesson.completed"
                                class="size-4 stroke-3 text-pen-green"
                                role="img"
                                :aria-label="$t('Terminée')"
                            />
                            <Lock
                                v-else-if="!lesson.unlocked"
                                class="size-4"
                                role="img"
                                :aria-label="$t('Verrouillée')"
                            />
                            <LessonIcon v-else :type="lesson.type" class="text-ink-soft" />
                        </span>
                        <span class="min-w-0 flex-1">
                            {{ lesson.title }}
                            <span v-if="!lesson.is_required && !compact" class="text-sm text-ink-soft"
                                >({{ $t('facultative') }})</span
                            >
                        </span>
                        <span v-if="!compact" class="shrink-0 text-sm text-ink-soft tabular">{{
                            formatDuration(lesson.duration_min)
                        }}</span>
                    </Link>
                </li>
            </ul>
        </li>
    </ol>
</template>
