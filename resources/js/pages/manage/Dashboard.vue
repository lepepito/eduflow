<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed } from 'vue';
import ColumnChart from '@/components/charts/ColumnChart.vue';
import CourseCover from '@/components/CourseCover.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import StatTile from '@/components/StatTile.vue';
import StatusTag from '@/components/StatusTag.vue';
import TodayLine from '@/components/TodayLine.vue';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import manage from '@/routes/manage';
import proctor from '@/routes/proctor';

const props = defineProps<{
    figures: {
        learners: number;
        enrollments: number;
        completed: number;
        progress: number;
        pass_rate: number | null;
        certificates: number;
    };
    weeks: { from: string; count: number }[];
    courses: {
        title: string;
        slug: string;
        cover: string;
        owner: string;
        learners: number;
        silent: number;
        progress: number;
        mean: number | null;
        pass_rate: number | null;
    }[];
    todo: { to_schedule: number; to_validate: number; to_publish: number; appeals: number };
    exams: {
        id: number;
        title: string;
        opens_at: string;
        closes_at: string;
        course: { title: string; cover: string };
        rooms: { id: number; name: string }[];
        is_open: boolean;
    }[];
}>();

const chart = computed(() =>
    props.weeks.map((week) => ({
        label: formatDate(week.from, 'short'),
        value: week.count,
        detail: t('semaine du :date', { date: formatDate(week.from, 'short') }),
    })),
);
const tasks = computed(() =>
    [
        {
            count: props.todo.appeals,
            text: tn(props.todo.appeals, ':count recours attend une réponse', ':count recours attendent une réponse'),
            href: manage.appeals.index(),
        },
        {
            count: props.todo.to_validate,
            text: tn(props.todo.to_validate, ':count note à valider en jury', ':count notes à valider en jury'),
            href: manage.jury.index(),
        },
        {
            count: props.todo.to_publish,
            text: tn(props.todo.to_publish, ':count note validée à publier', ':count notes validées à publier'),
            href: manage.jury.index(),
        },
        {
            count: props.todo.to_schedule,
            text: tn(props.todo.to_schedule, ':count examen sans date', ':count examens sans date'),
            href: manage.exams.index(),
        },
    ].filter((task) => task.count > 0),
);
</script>

<template>
    <Head :title="$t('Tableau de bord')" />
    <TodayLine />

    <div class="mt-8 grid grid-cols-2 gap-x-8 lg:grid-cols-4">
        <StatTile
            :label="$t('Apprenants suivis')"
            :value="formatNumber(figures.learners)"
            :detail="$tn(figures.enrollments, ':count inscription', ':count inscriptions')"
        />
        <StatTile
            :label="$t('Progression moyenne')"
            :value="`${figures.progress} %`"
            :detail="$tn(figures.completed, ':count parcours terminé', ':count parcours terminés')"
        />
        <StatTile
            :label="$t('Réussite aux épreuves')"
            :value="figures.pass_rate === null ? '–' : `${figures.pass_rate} %`"
            :detail="$t('notes publiées au-dessus de 10')"
        />
        <StatTile :label="$t('Certificats valides')" :value="formatNumber(figures.certificates)" />
    </div>

    <div class="mt-12 grid grid-cols-1 gap-x-12 gap-y-12 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
        <section>
            <SectionTitle :title="$t('À décider')" />
            <p v-if="tasks.length === 0" class="border-t border-rule-strong py-5 text-ink-soft">
                {{ $t("Rien n'attend votre décision.") }}
            </p>
            <ul v-else class="border-t border-rule-strong">
                <li v-for="task in tasks" :key="task.text" class="border-b">
                    <Link
                        :href="task.href"
                        class="flex items-center justify-between gap-4 py-3 font-medium hover:text-pen-blue"
                        >{{ task.text
                        }}<span class="text-sm font-normal text-pen-blue underline underline-offset-4">{{
                            $t('Ouvrir')
                        }}</span></Link
                    >
                </li>
            </ul>
            <SectionTitle class="mt-10" :title="$t('Examens')" />
            <p v-if="exams.length === 0" class="border-t border-rule-strong py-5 text-ink-soft">
                {{ $t('Aucun examen à venir.') }}
            </p>
            <ul v-else class="border-t border-rule-strong">
                <li v-for="exam in exams" :key="exam.id" class="border-b py-3">
                    <p class="flex items-center gap-2 font-medium">
                        {{ exam.title }}<StatusTag v-if="exam.is_open" tone="red">{{ $t('En cours') }}</StatusTag>
                    </p>
                    <p class="text-sm text-ink-soft">
                        {{
                            exam.is_open
                                ? $t('fermeture :date', { date: formatDateTime(exam.closes_at) })
                                : formatDateTime(exam.opens_at)
                        }}
                    </p>
                    <p v-if="exam.is_open" class="mt-1 flex flex-wrap gap-3 text-sm">
                        <Link
                            v-for="room in exam.rooms"
                            :key="room.id"
                            :href="proctor.rooms.show(room.id)"
                            class="text-pen-blue underline underline-offset-4"
                            >{{ $t('Suivre :room', { room: room.name }) }}</Link
                        >
                    </p>
                </li>
            </ul>
        </section>
        <ColumnChart
            :title="$t('Inscriptions')"
            :value-label="$t('par semaine, sur douze semaines')"
            :data="chart"
            :label-every="3"
            :height="230"
        />
    </div>

    <section class="mt-14">
        <SectionTitle
            :title="$t('Par cours')"
            :description="$t('Risque d\'abandon : inscrits sans activité depuis deux semaines.')"
        >
            <Button variant="outline" size="sm" as-child
                ><a :href="manage.export.url()"><Download />{{ $t('Exporter (CSV)') }}</a></Button
            >
        </SectionTitle>
        <div class="relative overflow-x-auto">
            <table class="w-full min-w-3xl">
                <thead class="border-b border-rule-strong text-sm text-ink-soft">
                    <tr>
                        <th class="py-2 text-start font-medium">{{ $t('Cours') }}</th>
                        <th class="py-2 text-end font-medium">{{ $t('Inscrits') }}</th>
                        <th class="w-48 py-2 ps-8 text-start font-medium">{{ $t('Progression') }}</th>
                        <th class="py-2 text-end font-medium">{{ $t('Moyenne') }}</th>
                        <th class="py-2 text-end font-medium">{{ $t('Réussite') }}</th>
                        <th class="py-2 text-end font-medium">{{ $t('Risque') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="course in courses" :key="course.slug" class="border-b">
                        <td class="py-2.5">
                            <span class="flex items-center gap-3"
                                ><CourseCover :title="course.title" :cover="course.cover" size="sm" /><span
                                    ><span class="block font-medium">{{ course.title }}</span
                                    ><span class="block text-sm text-ink-soft">{{ course.owner }}</span></span
                                ></span
                            >
                        </td>
                        <td class="py-2.5 text-end tabular">{{ course.learners }}</td>
                        <td class="py-2.5 ps-8">
                            <span class="flex items-center gap-2"
                                ><Progress :value="course.progress" /><span
                                    class="w-11 shrink-0 text-end text-sm text-ink-soft tabular"
                                    >{{ course.progress }} %</span
                                ></span
                            >
                        </td>
                        <td class="py-2.5 text-end">
                            <ScoreMark v-if="course.mean !== null" :value="course.mean" /><span
                                v-else
                                class="text-ink-soft"
                                >–</span
                            >
                        </td>
                        <td class="py-2.5 text-end tabular">
                            {{ course.pass_rate === null ? '–' : `${course.pass_rate} %` }}
                        </td>
                        <td
                            class="py-2.5 text-end tabular"
                            :class="course.silent ? 'font-bold text-pen-red' : 'text-ink-soft'"
                        >
                            {{ course.silent }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
