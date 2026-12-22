<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, History } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatNumber, formatScore } from '@/lib/format';
import manage from '@/routes/manage';
import type { SimilarityFlag } from '@/types';

type Grade = {
    id: number;
    value: number;
    status: 'draft' | 'validated' | 'published';
    published_at: string | null;
    appeals_count: number;
    learner: { name: string; registration_number: string | null };
    copy: string | null;
    rectifications: {
        id: number;
        old_value: number;
        new_value: number;
        reason: string;
        created_at: string;
        author: string;
    }[];
};
const props = defineProps<{
    course: { title: string; slug: string; pass_mark: number };
    evaluation: { id: number; title: string } | null;
    waiting: number;
    grades: Grade[];
    flags: SimilarityFlag[];
}>();

const params = props.evaluation
    ? { course: props.course.slug, evaluation: props.evaluation.id }
    : { course: props.course.slug };
const keep = { preserveScroll: true };
const count = (status: Grade['status']) => props.grades.filter((grade) => grade.status === status).length;
const mean = computed(() => props.grades.reduce((sum, grade) => sum + grade.value, 0) / props.grades.length);
const passed = computed(() => props.grades.filter((grade) => grade.value >= props.course.pass_mark).length);
const states = {
    draft: ['neutral', 'Proposée'],
    validated: ['blue', 'Validée'],
    published: ['green', 'Publiée'],
} as const;

const rectifying = ref<Grade | null>(null);
const form = useForm({ value: 0, reason: '' });
const open = (grade: Grade) => {
    rectifying.value = grade;
    form.clearErrors();
    form.value = grade.value;
    form.reason = '';
};
const history = ref<number | null>(null);
const methods: Record<string, string> = { shared_errors: 'Mêmes erreurs', text: 'Texte presque identique' };
</script>

<template>
    <Head :title="evaluation?.title ?? $t('Note finale')" />
    <PageHeader
        :title="evaluation?.title ?? $t('Note finale')"
        :description="course.title"
        :back="{ label: $t('Jury'), href: manage.jury.index() }"
    >
        <template #actions>
            <Button v-if="grades.length" variant="outline" as-child
                ><a :href="manage.jury.export.url(params)"><Download />{{ $t('Procès-verbal (CSV)') }}</a></Button
            >
            <ConfirmButton
                v-if="count('draft')"
                variant="default"
                :destructive="false"
                :title="$tn(count('draft'), 'Valider :count note ?', 'Valider :count notes ?')"
                :description="
                    waiting
                        ? $tn(
                              waiting,
                              ':count copie n\'est pas encore notée : elle sera validée plus tard.',
                              ':count copies ne sont pas encore notées : elles seront validées plus tard.',
                          )
                        : $t('Les apprenants ne les verront qu\'après la publication.')
                "
                :action="$t('Valider en jury')"
                @confirm="router.post(manage.jury.validate.url(params), {}, keep)"
            />
            <ConfirmButton
                v-if="count('validated')"
                variant="default"
                :destructive="false"
                :title="$tn(count('validated'), 'Publier :count note ?', 'Publier :count notes ?')"
                :description="
                    evaluation
                        ? $t(
                              'Chaque apprenant sera prévenu. Ensuite, une note ne change plus que par rectification motivée.',
                          )
                        : $t('Chaque apprenant sera prévenu, et les certificats des reçus seront délivrés.')
                "
                :action="$t('Publier')"
                @confirm="router.post(manage.jury.publish.url(params), {}, keep)"
            />
        </template>
    </PageHeader>

    <EmptyState
        v-if="grades.length === 0"
        :title="$t('Aucune note pour l\'instant')"
        :body="
            evaluation
                ? $t('Les notes arrivent ici dès que les copies sont entièrement corrigées.')
                : $t('La note finale se calcule quand toutes ses composantes sont publiées.')
        "
    />
    <template v-else>
        <p class="mb-6">
            {{
                $join(
                    $tn(grades.length, ':count note', ':count notes'),
                    $t('moyenne :mean', { mean: formatNumber(mean, 2) }),
                    $tn(passed, ':count au-dessus du seuil', ':count au-dessus du seuil'),
                )
            }}<template v-if="waiting"
                >. {{ $tn(waiting, ':count copie reste à corriger', ':count copies restent à corriger') }}</template
            >.
        </p>

        <section v-if="flags.length" class="mb-10">
            <SectionTitle
                :title="$t('Copies à comparer')"
                :description="
                    $t(
                        'Le jury décide. Une ressemblance retenue reste au journal, la note se corrige ensuite à la main.',
                    )
                "
            />
            <ul class="border-t border-rule-strong">
                <li
                    v-for="flag in flags"
                    :key="flag.id"
                    class="flex flex-wrap items-center gap-x-5 gap-y-2 border-b py-3"
                >
                    <div class="min-w-0 flex-1 basis-72">
                        <p class="font-medium">{{ flag.copies.join(' / ') }}</p>
                        <p class="text-sm text-ink-soft">
                            {{
                                $join(
                                    $t(methods[flag.method] ?? flag.method),
                                    flag.details?.shared &&
                                        $tn(
                                            flag.details.shared,
                                            ':count réponse fausse identique',
                                            ':count réponses fausses identiques',
                                        ),
                                    `${formatNumber(flag.score)} %`,
                                )
                            }}
                        </p>
                    </div>
                    <template v-if="flag.status === 'open'">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="router.put(manage.jury.flag.url(flag.id), { status: 'dismissed' }, keep)"
                            >{{ $t('Écarter') }}</Button
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            class="text-pen-red"
                            @click="router.put(manage.jury.flag.url(flag.id), { status: 'confirmed' }, keep)"
                            >{{ $t('Retenir') }}</Button
                        >
                    </template>
                    <template v-else
                        ><StatusTag :tone="flag.status === 'confirmed' ? 'red' : 'neutral'">{{
                            flag.status === 'confirmed' ? $t('Retenue') : $t('Écartée')
                        }}</StatusTag
                        ><button
                            type="button"
                            class="text-sm text-ink-soft underline underline-offset-4"
                            @click="router.put(manage.jury.flag.url(flag.id), { status: 'open' }, keep)"
                        >
                            {{ $t('Revenir') }}
                        </button></template
                    >
                </li>
            </ul>
        </section>

        <div class="relative overflow-x-auto">
            <table class="w-full min-w-2xl">
                <thead class="border-b border-rule-strong text-sm text-ink-soft">
                    <tr>
                        <th class="py-2 text-start font-medium">{{ $t('Apprenant') }}</th>
                        <th v-if="evaluation" class="py-2 text-start font-medium">{{ $t('Copie') }}</th>
                        <th class="py-2 text-start font-medium">{{ $t('État') }}</th>
                        <th class="py-2 text-end font-medium">{{ $t('Note') }}</th>
                        <th class="w-44"><span class="sr-only">{{ $t('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="grade in grades" :key="grade.id">
                        <tr :class="{ 'border-b': history !== grade.id }">
                            <td class="py-2.5 pe-4">
                                <span class="block font-medium">{{ grade.learner.name }}</span
                                ><span class="text-sm text-ink-soft">{{ grade.learner.registration_number }}</span>
                            </td>
                            <td v-if="evaluation" class="py-2.5 pe-4 font-mono text-sm" dir="ltr">{{ grade.copy }}</td>
                            <td class="py-2.5 pe-4">
                                <span class="flex flex-wrap items-center gap-2">
                                    <StatusTag :tone="states[grade.status][0]">{{
                                        $t(states[grade.status][1])
                                    }}</StatusTag>
                                    <button
                                        v-if="grade.rectifications.length"
                                        type="button"
                                        class="inline-flex items-center gap-1 text-sm text-pen-red underline underline-offset-4"
                                        :aria-expanded="history === grade.id"
                                        @click="history = history === grade.id ? null : grade.id"
                                    >
                                        <History class="size-3.5" />{{
                                            $tn(
                                                grade.rectifications.length,
                                                ':count rectification',
                                                ':count rectifications',
                                            )
                                        }}
                                    </button>
                                </span>
                            </td>
                            <td class="py-2.5 text-end"><ScoreMark :value="grade.value" :pass="course.pass_mark" /></td>
                            <td class="py-2.5 text-end">
                                <Button
                                    v-if="grade.status === 'published'"
                                    variant="ghost"
                                    size="sm"
                                    @click="open(grade)"
                                    >{{ $t('Rectifier') }}</Button
                                >
                            </td>
                        </tr>
                        <tr v-if="history === grade.id" class="border-b">
                            <td :colspan="evaluation ? 5 : 4" class="pb-4">
                                <ol class="ms-1 space-y-3 border-s-2 border-margin ps-5">
                                    <li v-for="change in grade.rectifications" :key="change.id">
                                        <p>
                                            <s class="hand text-lg text-pen-red" dir="ltr">{{
                                                formatScore(change.old_value)
                                            }}</s> <span class="ms-2 hand text-lg text-pen-green" dir="ltr">{{
                                                formatScore(change.new_value)
                                            }}</span>
                                        </p>
                                        <p>{{ change.reason }}</p>
                                        <p class="text-sm text-ink-soft">
                                            {{ $join(change.author, formatDateTime(change.created_at)) }}
                                        </p>
                                    </li>
                                </ol>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </template>

    <Dialog :open="rectifying !== null" @update:open="rectifying = null">
        <DialogContent>
            <form
                v-if="rectifying"
                class="grid gap-5"
                @submit.prevent="
                    form.submit(manage.jury.rectify(rectifying.id), { ...keep, onSuccess: () => (rectifying = null) })
                "
            >
                <DialogHeader
                    ><DialogTitle>{{ $t('Rectifier la note de :name', { name: rectifying.learner.name }) }}</DialogTitle
                    ><DialogDescription>{{
                        $t(
                            "L'ancienne note, la nouvelle, le motif et votre nom sont conservés. L'apprenant est prévenu.",
                        )
                    }}</DialogDescription></DialogHeader
                >
                <div class="flex items-end gap-5">
                    <p>
                        <span class="block text-sm text-ink-soft">{{ $t('Note actuelle') }}</span
                        ><ScoreMark :value="rectifying.value" :pass="course.pass_mark" size="lg" />
                    </p>
                    <Field :label="$t('Nouvelle note sur 20')" for="value" :error="form.errors.value"
                        ><Input
                            id="value"
                            v-model.number="form.value"
                            type="number"
                            min="0"
                            max="20"
                            step="0.01"
                            required
                            class="w-28 text-lg"
                    /></Field>
                </div>
                <Field
                    :label="$t('Motif')"
                    for="reason"
                    :hint="$t('Obligatoire, 10 caractères au moins.')"
                    :error="form.errors.reason"
                    ><Textarea id="reason" v-model="form.reason" required minlength="10" maxlength="1000"
                /></Field>
                <DialogFooter
                    ><Button type="submit" :disabled="form.processing || form.value === rectifying.value">{{
                        $t('Rectifier la note')
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
