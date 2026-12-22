<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuestionReview from '@/components/questions/QuestionReview.vue';
import Statement from '@/components/questions/Statement.vue';
import type { BankQuestion } from '@/components/teach/QuestionForm.vue';
import QuestionForm from '@/components/teach/QuestionForm.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { formatNumber } from '@/lib/format';
import teach from '@/routes/teach';
import type { Question, QuestionKind } from '@/types';

const props = defineProps<{
    bank: { id: number; title: string; course: string | null };
    questions: BankQuestion[];
    types: { value: QuestionKind; label: string; is_manual: boolean }[];
}>();

const search = ref('');
const theme = ref('');
const type = ref('');
const themes = computed(() => [...new Set(props.questions.map((question) => question.theme))].sort());
const shown = computed(() =>
    props.questions.filter(
        (question) =>
            (!theme.value || question.theme === theme.value) &&
            (!type.value || question.type === type.value) &&
            question.statement.toLowerCase().includes(search.value.toLowerCase().trim()),
    ),
);

const editing = ref<BankQuestion | null>(null);
const isOpen = ref(false);
const edit = (question: BankQuestion | null) => {
    editing.value = question;
    isOpen.value = true;
};
const opened = ref<number | null>(null);
const levels = ['Facile', 'Moyenne', 'Difficile'];
const asQuestion = (question: BankQuestion) => ({ ...question, position: 0, answer: null }) as unknown as Question;
/** Une question réussie surtout par ceux qui ratent le reste est probablement mal posée. */
const isSuspicious = (question: BankQuestion) =>
    question.stats?.discrimination !== null &&
    question.stats?.discrimination !== undefined &&
    question.stats.discrimination < 0;
</script>

<template>
    <Head :title="bank.title" />
    <PageHeader
        :title="bank.title"
        :description="bank.course ?? undefined"
        :back="{ label: $t('Banques de questions'), href: teach.banks.index() }"
    >
        <template #actions
            ><Button @click="edit(null)"><Plus />{{ $t('Ajouter une question') }}</Button></template
        >
    </PageHeader>

    <EmptyState
        v-if="questions.length === 0"
        :title="$t('La banque est vide')"
        :body="$t('Ajoutez des questions, puis regroupez-les par thème : les sujets piochent dedans.')"
    />
    <template v-else>
        <div class="mb-5 flex flex-wrap items-center gap-3">
            <Input
                v-model="search"
                type="search"
                class="max-w-64"
                :placeholder="$t('Chercher dans les énoncés')"
                :aria-label="$t('Chercher dans les énoncés')"
            />
            <NativeSelect v-model="theme" class="w-48" :aria-label="$t('Thème')"
                ><option value="">{{ $t('Tous les thèmes') }}</option>
                <option v-for="item in themes" :key="item" :value="item">{{ item }}</option></NativeSelect
            >
            <NativeSelect v-model="type" class="w-48" :aria-label="$t('Type')"
                ><option value="">{{ $t('Tous les types') }}</option>
                <option v-for="item in types" :key="item.value" :value="item.value">
                    {{ $t(item.label) }}
                </option></NativeSelect
            >
            <span class="ms-auto text-sm text-ink-soft">{{
                $tn(shown.length, ':count question', ':count questions')
            }}</span>
        </div>
        <ul class="border-t border-rule-strong">
            <li v-for="question in shown" :key="question.id" class="border-b py-3">
                <div class="flex items-start gap-4">
                    <button
                        type="button"
                        class="min-w-0 flex-1 text-start"
                        :aria-expanded="opened === question.id"
                        @click="opened = opened === question.id ? null : question.id"
                    >
                        <Statement :text="question.statement" class="line-clamp-2" />
                        <span class="mt-0.5 block text-sm text-ink-soft">
                            {{
                                $join(
                                    question.theme,
                                    $t(question.type_label).toLowerCase(),
                                    $t(levels[question.difficulty - 1]).toLowerCase(),
                                    $tn(question.points, ':count pt', ':count pts', formatNumber(question.points, 2)),
                                    question.weight > 1 && $t('poids :n', { n: question.weight }),
                                )
                            }}
                        </span>
                        <span
                            v-if="question.stats?.count"
                            class="mt-0.5 flex flex-wrap items-center gap-x-3 text-sm"
                            :class="isSuspicious(question) ? 'text-pen-red' : 'text-ink-soft'"
                        >
                            <TriangleAlert v-if="isSuspicious(question)" class="size-4" aria-hidden="true" />
                            {{
                                $t(':percent % de réussite sur :n copies', {
                                    percent: Math.round(question.stats.difficulty * 100),
                                    n: question.stats.count,
                                })
                            }}
                            <template v-if="isSuspicious(question)">{{
                                $t('À relire : les meilleurs candidats la ratent plus que les autres.')
                            }}</template>
                        </span>
                    </button>
                    <Button variant="ghost" size="icon-sm" :aria-label="$t('Modifier')" @click="edit(question)"
                        ><Pencil
                    /></Button>
                    <ConfirmButton
                        :title="$t('Retirer cette question ?')"
                        :description="$t('Elle ne sera plus tirée. Les copies qui la contiennent déjà la gardent.')"
                        :action="$t('Retirer')"
                        variant="ghost"
                        size="icon-sm"
                        @confirm="
                            router.delete(teach.banks.questions.destroy.url({ bank: bank.id, question: question.id }), {
                                preserveScroll: true,
                            })
                        "
                    >
                        <Trash2 /><span class="sr-only">{{ $t('Retirer') }}</span>
                    </ConfirmButton>
                </div>
                <div v-if="opened === question.id" class="mt-3 border-s-2 border-margin ps-5">
                    <QuestionReview :question="asQuestion(question)" />
                    <ul v-if="question.rubric" class="mt-2 text-sm text-ink-soft">
                        <li v-for="line in question.rubric" :key="line.label">
                            {{ line.label }} :
                            {{ $tn(line.points, ':count pt', ':count pts', formatNumber(line.points, 2)) }}
                        </li>
                    </ul>
                    <p v-if="question.explanation" dir="auto" class="mt-2 text-pen-green">{{ question.explanation }}</p>
                </div>
            </li>
        </ul>
    </template>

    <Dialog v-model:open="isOpen">
        <DialogContent class="max-h-[92svh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>{{ editing ? $t('Modifier la question') : $t('Nouvelle question') }}</DialogTitle>
                <DialogDescription>{{
                    editing
                        ? $t(
                              "Si elle a déjà été tirée, une nouvelle version est créée et l'ancienne reste dans les copies passées.",
                          )
                        : $t('Elle pourra être tirée dès le prochain sujet.')
                }}</DialogDescription>
            </DialogHeader>
            <QuestionForm
                :key="editing?.id ?? 'new'"
                :bank-id="bank.id"
                :question="editing"
                :types="types"
                :themes="themes"
                @done="isOpen = false"
            />
        </DialogContent>
    </Dialog>
</template>
