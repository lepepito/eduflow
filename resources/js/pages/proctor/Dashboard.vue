<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatDuration } from '@/lib/format';
import proctor from '@/routes/proctor';
import type { RoomSummary } from '@/types';

defineProps<{ open: RoomSummary[]; upcoming: RoomSummary[]; closed: RoomSummary[] }>();
</script>

<template>
    <Head :title="$t('Salles d\'examen')" />
    <PageHeader :title="$t('Salles d\'examen')" />

    <EmptyState
        v-if="!open.length && !upcoming.length && !closed.length"
        :title="$t('Aucune salle')"
        :body="$t('Le responsable pédagogique vous affecte aux salles. Elles apparaîtront ici.')"
    />

    <section v-if="open.length" class="mb-14">
        <SectionTitle :title="$t('En ce moment')" />
        <ul class="grid grid-cols-1 gap-6 md:grid-cols-2">
            <li v-for="room in open" :key="room.id" class="flex flex-col border border-rule-strong">
                <!-- Le tableau noir de la salle -->
                <div class="flex items-baseline justify-between gap-4 bg-[#15201c] px-5 py-3 text-[#eef3ec]">
                    <strong class="hand text-xl">{{ room.name }}</strong
                    ><span class="text-sm">{{
                        $t('fermeture :date', { date: formatDateTime(room.evaluation.closes_at) })
                    }}</span>
                </div>
                <div class="flex flex-1 flex-col p-5">
                    <h3 class="text-lg leading-snug font-bold">{{ room.evaluation.title }}</h3>
                    <p class="text-sm text-ink-soft">
                        {{ $join(room.course.title, formatDuration(room.evaluation.duration_min ?? 0)) }}
                    </p>
                    <p class="mt-3">
                        {{
                            $join(
                                $tn(room.open, ':count candidat compose', ':count candidats composent'),
                                $tn(room.started - room.open, ':count copie remise', ':count copies remises'),
                            )
                        }}
                    </p>
                    <Button class="mt-4 self-start" size="lg" as-child
                        ><Link :href="proctor.rooms.show(room.id)">{{ $t('Entrer dans la salle') }}</Link></Button
                    >
                </div>
            </li>
        </ul>
    </section>

    <section
        v-for="group in [
            { title: 'À venir', rooms: upcoming },
            { title: 'Terminées', rooms: closed },
        ].filter((item) => item.rooms.length)"
        :key="group.title"
        class="mb-12"
    >
        <SectionTitle :title="$t(group.title)" />
        <ul class="border-t border-rule-strong">
            <li v-for="room in group.rooms" :key="room.id" class="group relative flex items-center gap-4 border-b py-3">
                <CourseCover :title="room.course.title" :cover="room.course.cover" size="sm" />
                <div class="min-w-0 flex-1">
                    <Link
                        :href="proctor.rooms.show(room.id)"
                        class="font-medium group-hover:text-pen-blue after:absolute after:inset-0"
                        >{{ room.evaluation.title }}</Link
                    >
                    <p class="text-sm text-ink-soft">
                        {{ $join(room.name, formatDateTime(room.evaluation.opens_at)) }}
                    </p>
                </div>
                <span class="text-sm text-ink-soft">{{
                    room.started
                        ? $tn(room.started, ':count copie', ':count copies')
                        : $t(':n places', { n: room.capacity })
                }}</span>
            </li>
        </ul>
    </section>
</template>
