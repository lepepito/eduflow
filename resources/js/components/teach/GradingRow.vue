<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CourseCover from '@/components/CourseCover.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import teach from '@/routes/teach';
import type { GradingItem } from '@/types';

defineProps<{ item: GradingItem }>();
</script>

<template>
    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b py-3">
        <CourseCover :title="item.course.title" :cover="item.course.cover" size="sm" />
        <div class="min-w-0 flex-1 basis-48">
            <p class="font-medium">{{ item.title }}</p>
            <p class="text-sm text-ink-soft">{{ item.course.title }}</p>
        </div>
        <div class="flex flex-wrap gap-1.5">
            <StatusTag v-if="item.arbitration" tone="red">{{
                $tn(item.arbitration, ':count arbitrage', ':count arbitrages')
            }}</StatusTag>
            <StatusTag v-if="item.first" tone="blue">{{ $tn(item.first, ':count copie', ':count copies') }}</StatusTag>
            <StatusTag v-if="item.second" tone="amber">{{
                $tn(item.second, ':count seconde lecture', ':count secondes lectures')
            }}</StatusTag>
        </div>
        <Button as-child><Link :href="teach.grading.next(item.id)">{{ $t('Corriger') }}</Link></Button>
    </li>
</template>
