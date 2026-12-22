<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import StatTile from '@/components/StatTile.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatDate, formatDuration, formatTime } from '@/lib/format';
import { join, t } from '@/lib/i18n';
import type { LiveSummary } from '@/live/types';
import teach from '@/routes/teach';

type Status = 'present' | 'partial' | 'absent';
const props = defineProps<{
    session: LiveSummary;
    minutes: number;
    threshold: number;
    rows: {
        id: number;
        name: string;
        registration_number: string | null;
        joined_at: string | null;
        last_seen_at: string | null;
        minutes: number;
        percent: number;
        status: Status;
    }[];
}>();
const labels: Record<Status, ['green' | 'amber' | 'red', string]> = {
    present: ['green', 'Présent'],
    partial: ['amber', 'Présence partielle'],
    absent: ['red', 'Absent'],
};
const count = (status: Status) => props.rows.filter((row) => row.status === status).length;
const description = computed(() =>
    join(formatDate(props.session.starts_at), props.session.group ?? t('Tous les groupes')),
);
</script>

<template>
    <Head :title="$t('Présences : :title', { title: session.title })" />
    <PageHeader
        :title="session.title"
        :description="description"
        :back="{
            label: $t('Classes en direct : :course', { course: session.course.title }),
            href: teach.live.index(session.course.slug),
        }"
    >
        <template #actions
            ><Button variant="outline" as-child
                ><a :href="teach.live.export.url(session.id)"
                    ><Download />{{ $t('Feuille de présence (CSV)') }}</a
                ></Button
            ></template
        >
    </PageHeader>

    <div class="mb-10 grid grid-cols-2 gap-x-8 lg:grid-cols-4">
        <StatTile :label="$t('Durée réelle')" :value="formatDuration(minutes)" />
        <StatTile
            :label="$t('Présents')"
            :value="String(count('present'))"
            :detail="$t('au moins :percent % de la classe', { percent: threshold })"
        />
        <StatTile :label="$t('Présences partielles')" :value="String(count('partial'))" />
        <StatTile :label="$t('Absents')" :value="String(count('absent'))" />
    </div>

    <div class="relative overflow-x-auto">
        <table class="w-full min-w-2xl">
            <thead class="border-b border-rule-strong text-sm text-ink-soft">
                <tr>
                    <th class="py-2 text-start font-medium">{{ $t('Apprenant') }}</th>
                    <th class="py-2 text-start font-medium">{{ $t('Arrivée') }}</th>
                    <th class="py-2 text-start font-medium">{{ $t('Dernier signe') }}</th>
                    <th class="w-56 py-2 text-start font-medium">{{ $t('Temps en classe') }}</th>
                    <th class="py-2 text-end font-medium">{{ $t('Présence') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.id" class="border-b">
                    <td class="py-2.5">
                        <span class="block font-medium">{{ row.name }}</span
                        ><span class="text-sm text-ink-soft">{{ row.registration_number }}</span>
                    </td>
                    <td class="py-2.5 tabular">{{ row.joined_at ? formatTime(row.joined_at) : '–' }}</td>
                    <td class="py-2.5 tabular">{{ row.last_seen_at ? formatTime(row.last_seen_at) : '–' }}</td>
                    <td class="py-2.5">
                        <span class="flex items-center gap-3"
                            ><Progress :value="row.percent" :tone="row.status === 'present' ? 'green' : 'blue'" /><span
                                class="w-16 shrink-0 text-end text-sm text-ink-soft tabular"
                                >{{ formatDuration(row.minutes) }}</span
                            ></span
                        >
                    </td>
                    <td class="py-2.5 text-end">
                        <StatusTag :tone="labels[row.status][0]">{{ $t(labels[row.status][1]) }}</StatusTag>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
