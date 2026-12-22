<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import learn from '@/routes/learn';

export type AdviceItem = { theme: string; percent: number; lessons: { key: string; title: string }[] };

/** Leçons à revoir, d'après les questions ratées (A5). */
defineProps<{ items: AdviceItem[]; course: string }>();
</script>

<template>
    <ul class="border-t border-rule-strong">
        <li v-for="item in items" :key="item.theme" class="border-b py-3">
            <p class="flex items-baseline justify-between gap-4">
                <span class="font-medium">{{ item.theme }}</span>
                <span class="shrink-0 text-sm text-pen-red">{{
                    $t(':percent % des points', { percent: item.percent })
                }}</span>
            </p>
            <ul class="mt-1">
                <li v-for="lesson in item.lessons" :key="lesson.key">
                    <Link
                        :href="learn.lessons.show({ course, key: lesson.key })"
                        class="text-pen-blue underline underline-offset-4"
                        >{{ lesson.title }}</Link
                    >
                </li>
            </ul>
        </li>
    </ul>
</template>
