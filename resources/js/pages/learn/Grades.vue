<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { ref } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import StatusTag from '@/components/StatusTag.vue';
import { outOf } from '@/lib/displayFormats';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatScore } from '@/lib/format';
import learn from '@/routes/learn';
import type { CourseCard } from '@/types';

type Grade = {
    id: number;
    label: string | null;
    value: number;
    attempt_id: number | null;
    published_at: string;
    rectifications: { old_value: number; new_value: number; reason: string; created_at: string }[];
    appeal: {
        status: 'open' | 'accepted' | 'rejected';
        message: string;
        response: string | null;
        created_at: string;
    } | null;
};
defineProps<{
    courses: {
        course: Pick<CourseCard, 'title' | 'slug' | 'code' | 'cover'>;
        pass_mark: number;
        final: Grade | null;
        grades: Grade[];
    }[];
}>();

const contested = ref<Grade | null>(null);
const form = useForm({ message: '' });
const send = () =>
    form.submit(learn.grades.appeal(contested.value!.id), {
        preserveScroll: true,
        onSuccess: () => ((contested.value = null), form.reset()),
    });
const appeals = {
    open: ['amber', 'Recours en cours'],
    accepted: ['green', 'Recours accepté'],
    rejected: ['neutral', 'Recours rejeté'],
} as const;
</script>

<template>
    <Head :title="$t('Notes')" />
    <PageHeader :title="$t('Notes')">
        <template v-if="courses.length" #actions>
            <Button variant="outline" as-child
                ><a :href="learn.grades.transcript.url()"><Download />{{ $t('Relevé de notes (PDF)') }}</a></Button
            >
        </template>
    </PageHeader>
    <EmptyState
        v-if="courses.length === 0"
        :title="$t('Aucune note publiée')"
        :body="$t('Une note apparaît ici quand le jury la publie.')"
    />

    <section v-for="item in courses" :key="item.course.slug" class="mb-10 border-t border-rule-strong">
        <header class="flex items-center gap-4 border-b py-4">
            <CourseCover :title="item.course.title" :cover="item.course.cover" size="sm" />
            <h2 class="min-w-0 flex-1 text-lg font-bold">
                <Link :href="learn.courses.show(item.course.slug)" class="hover:text-pen-blue">{{
                    item.course.title
                }}</Link>
            </h2>
            <p v-if="item.final" class="text-end">
                <span class="block text-sm text-ink-soft">{{ $t('Note finale') }}</span
                ><ScoreMark :value="item.final.value" :pass="item.pass_mark" />
            </p>
        </header>
        <ul>
            <li v-for="grade in item.grades" :key="grade.id" class="border-b py-4">
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
                    <div class="min-w-0">
                        <Link
                            v-if="grade.attempt_id"
                            :href="learn.attempts.show(grade.attempt_id)"
                            class="font-medium underline underline-offset-4 hover:text-pen-blue"
                            >{{ grade.label }}</Link
                        >
                        <span v-else class="font-medium">{{ grade.label }}</span>
                        <span class="ms-3 text-sm text-ink-soft">{{
                            $t('publiée le :date', { date: formatDate(grade.published_at) })
                        }}</span>
                    </div>
                    <div class="flex items-baseline gap-4">
                        <StatusTag v-if="grade.appeal" :tone="appeals[grade.appeal.status][0]">{{
                            $t(appeals[grade.appeal.status][1])
                        }}</StatusTag>
                        <button
                            v-else
                            type="button"
                            class="text-sm text-ink-soft underline underline-offset-4 hover:text-pen-blue"
                            @click="contested = grade"
                        >
                            {{ $t('Contester') }}
                        </button>
                        <ScoreMark :value="grade.value" :pass="item.pass_mark" />
                    </div>
                </div>
                <p v-for="change in grade.rectifications" :key="change.created_at" class="mt-2 text-sm text-ink-soft">
                    <s class="hand text-pen-red" dir="ltr">{{ formatScore(change.old_value) }}</s>
                    {{
                        $t('rectifiée en :value le :date. Motif : :reason', {
                            value: formatScore(change.new_value),
                            date: formatDate(change.created_at),
                            reason: change.reason,
                        })
                    }}
                </p>
                <p v-if="grade.appeal?.response" class="mt-2 text-sm">
                    {{ $t('Réponse à votre recours : :text', { text: grade.appeal.response }) }}
                </p>
            </li>
        </ul>
    </section>

    <Dialog :open="contested !== null" @update:open="contested = null">
        <DialogContent>
            <form class="grid gap-5" @submit.prevent="send">
                <DialogHeader>
                    <DialogTitle>{{ $t('Contester une note') }}</DialogTitle>
                    <DialogDescription
                        >{{ $join(contested?.label, formatScore(contested?.value) + outOf()) }}.
                        {{ $t('Votre message est lu par le responsable pédagogique.') }}</DialogDescription
                    >
                </DialogHeader>
                <Field
                    :label="$t('Votre motif')"
                    for="message"
                    :hint="$t('Citez la question et expliquez ce qui vous paraît faux (20 caractères au moins).')"
                    :error="form.errors.message"
                >
                    <Textarea
                        id="message"
                        v-model="form.message"
                        required
                        minlength="20"
                        maxlength="2000"
                        class="min-h-32"
                    />
                </Field>
                <DialogFooter>
                    <Button type="button" variant="ghost" @click="contested = null">{{ $t('Annuler') }}</Button>
                    <Button type="submit" :disabled="form.processing">{{ $t('Envoyer le recours') }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
