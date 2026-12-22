<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CourseCover from '@/components/CourseCover.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatDuration } from '@/lib/format';
import type { LiveSummary } from '@/live/types';
import live from '@/routes/live';

/** Une classe en direct, à venir ou en cours, ou sa rediffusion. */
defineProps<{ session: LiveSummary }>();
</script>

<template>
    <li class="flex items-center gap-4 border-b py-3">
        <CourseCover :title="session.course.title" :cover="session.course.cover" size="sm" />
        <span class="min-w-0 flex-1">
            <span class="block font-medium">{{ session.title }}</span>
            <span class="block text-sm text-ink-soft">{{
                $join(session.host, formatDateTime(session.starts_at), formatDuration(session.duration_min))
            }}</span>
        </span>
        <Button v-if="session.state === 'live'" size="sm" as-child
            ><Link :href="live.show(session.id)">{{ $t('Rejoindre') }}</Link></Button
        >
        <Button v-else-if="session.has_recording" size="sm" variant="outline" as-child
            ><Link :href="live.show(session.id)">{{ $t('Revoir') }}</Link></Button
        >
        <StatusTag v-else>{{ $t('À venir') }}</StatusTag>
    </li>
</template>
