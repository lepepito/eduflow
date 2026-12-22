<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import ScoreMark from '@/components/ScoreMark.vue';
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
import { formatRelative } from '@/lib/format';
import manage from '@/routes/manage';

type Appeal = {
    id: number;
    message: string;
    status: 'open' | 'accepted' | 'rejected';
    response: string | null;
    created_at: string;
    learner: string;
    handler: string | null;
    grade: { id: number; value: number };
    evaluation: string;
    course: string;
    copy: string | null;
};
defineProps<{ appeals: Appeal[] }>();

const handled = ref<Appeal | null>(null);
const form = useForm<{ decision: 'accepted' | 'rejected'; response: string; value: number | null }>({
    decision: 'accepted',
    response: '',
    value: null,
});
const open = (appeal: Appeal, decision: 'accepted' | 'rejected') => {
    form.clearErrors();
    Object.assign(form, { decision, response: '', value: decision === 'accepted' ? appeal.grade.value : null });
    handled.value = appeal;
};
const states = {
    open: ['amber', 'En attente'],
    accepted: ['green', 'Accepté'],
    rejected: ['neutral', 'Rejeté'],
} as const;
</script>

<template>
    <Head :title="$t('Recours')" />
    <PageHeader :title="$t('Recours')" />
    <EmptyState
        v-if="appeals.length === 0"
        :title="$t('Aucun recours')"
        :body="$t('Un apprenant peut contester une note publiée depuis sa page de notes.')"
    />
    <ul v-else class="border-t border-rule-strong">
        <li
            v-for="appeal in appeals"
            :key="appeal.id"
            class="grid grid-cols-1 gap-x-8 gap-y-3 border-b py-6 md:grid-cols-[minmax(0,1fr)_auto]"
        >
            <div>
                <p class="flex flex-wrap items-center gap-2">
                    <strong class="text-lg">{{ appeal.learner }}</strong
                    ><StatusTag :tone="states[appeal.status][0]">{{ $t(states[appeal.status][1]) }}</StatusTag>
                </p>
                <p class="text-sm text-ink-soft">
                    {{
                        $join(
                            appeal.evaluation,
                            appeal.course,
                            appeal.copy && $t('copie :code', { code: appeal.copy }),
                            formatRelative(appeal.created_at),
                        )
                    }}
                </p>
                <blockquote dir="auto" class="mt-3 max-w-[65ch] border-s-2 border-margin ps-4 whitespace-pre-line">
                    {{ appeal.message }}
                </blockquote>
                <p v-if="appeal.response" class="mt-3 max-w-[65ch]">
                    <strong>{{ appeal.handler }}</strong> {{ appeal.response }}
                </p>
            </div>
            <div class="flex flex-col gap-3 md:items-end">
                <ScoreMark :value="appeal.grade.value" size="lg" />
                <div v-if="appeal.status === 'open'" class="flex gap-2">
                    <Button variant="outline" @click="open(appeal, 'rejected')">{{ $t('Rejeter') }}</Button
                    ><Button @click="open(appeal, 'accepted')">{{ $t('Accepter et rectifier') }}</Button>
                </div>
            </div>
        </li>
    </ul>

    <Dialog :open="handled !== null" @update:open="handled = null">
        <DialogContent>
            <form
                v-if="handled"
                class="grid gap-5"
                @submit.prevent="
                    form.submit(manage.appeals.update(handled.id), {
                        preserveScroll: true,
                        onSuccess: () => (handled = null),
                    })
                "
            >
                <DialogHeader
                    ><DialogTitle>{{
                        form.decision === 'accepted'
                            ? $t('Accepter le recours de :name', { name: handled.learner })
                            : $t('Rejeter le recours de :name', { name: handled.learner })
                    }}</DialogTitle
                    ><DialogDescription>{{
                        form.decision === 'accepted'
                            ? $t('La note est rectifiée avec votre réponse comme motif.')
                            : $t("La note ne change pas. L'apprenant reçoit votre réponse.")
                    }}</DialogDescription></DialogHeader
                >
                <Field
                    v-if="form.decision === 'accepted'"
                    :label="$t('Nouvelle note sur 20')"
                    for="value"
                    :error="form.errors.value"
                    ><Input
                        id="value"
                        :model-value="form.value ?? ''"
                        type="number"
                        min="0"
                        max="20"
                        step="0.01"
                        required
                        class="w-28"
                        @update:model-value="form.value = Number($event)"
                /></Field>
                <Field :label="$t('Votre réponse')" for="response" :error="form.errors.response"
                    ><Textarea
                        id="response"
                        v-model="form.response"
                        required
                        minlength="10"
                        maxlength="1000"
                        class="min-h-28"
                /></Field>
                <DialogFooter
                    ><Button type="submit" :disabled="form.processing">{{
                        form.decision === 'accepted' ? $t('Rectifier et répondre') : $t('Rejeter et répondre')
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
