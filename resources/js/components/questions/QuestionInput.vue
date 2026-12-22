<script setup lang="ts">
import { Paperclip, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import Statement from '@/components/questions/Statement.vue';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { formatBytes } from '@/lib/format';
import { HttpError } from '@/lib/http';
import { t } from '@/lib/i18n';
import type { AnswerValue, Question } from '@/types';

/** Saisie d'une réponse, pour les huit types de question. */
const props = defineProps<{
    question: Question;
    disabled?: boolean;
    upload?: (file: File) => Promise<{ media_id: number; name: string }>;
}>();
const answer = defineModel<AnswerValue>({ default: null });
const name = computed(() => `question-${props.question.id}`);

const toggleChoice = (id: string, isChecked: boolean) => {
    const others = (answer.value?.choices ?? []).filter((choice) => choice !== id);
    const choices = isChecked ? [...others, id] : others;
    answer.value = choices.length > 0 ? { choices } : null;
};

/** Trous et associations : une réponse par clé, retirée quand elle est vidée. */
const setKey = (group: 'blanks' | 'pairs', key: string, value: string) => {
    const entries = { ...answer.value?.[group], [key]: value };

    if (value === '') {
        delete entries[key];
    }

    answer.value = Object.keys(entries).length > 0 ? { [group]: entries } : null;
};

const setText = (key: 'text' | 'code', value: string) => (answer.value = value === '' ? null : { [key]: value });

// Dans un éditeur de code, la touche Tab indente au lieu de changer de champ. Échap rend la main au clavier.
function indent(event: KeyboardEvent) {
    const field = event.target as HTMLTextAreaElement;
    const { selectionStart: start, selectionEnd: end, value } = field;
    setText('code', `${value.slice(0, start)}    ${value.slice(end)}`);
    requestAnimationFrame(() => field.setSelectionRange(start + 4, start + 4));
}

const words = computed(() => (answer.value?.text ?? '').split(/\s+/).filter(Boolean).length);

const fileInput = ref<HTMLInputElement>();
const isUploading = ref(false);
const uploadError = ref('');

async function sendFile(file: File | undefined) {
    if (!file || !props.upload) {
        return;
    }

    uploadError.value = '';

    if (file.size > 10 * 1024 * 1024) {
        uploadError.value = t('Ce fichier pèse :size. La limite est de 10 Mo.', { size: formatBytes(file.size) });

        return;
    }

    isUploading.value = true;

    try {
        answer.value = await props.upload(file);
    } catch (error) {
        uploadError.value =
            error instanceof HttpError && error.status === 422
                ? t('Format refusé. Formats acceptés : pdf, docx, zip, images, code source.')
                : t("Le fichier n'est pas parti. Vérifiez le réseau, puis choisissez-le de nouveau.");
    } finally {
        isUploading.value = false;
    }
}
</script>

<template>
    <!-- Choix unique, choix multiple, vrai ou faux -->
    <fieldset v-if="['single', 'multiple', 'true_false'].includes(question.type)" :disabled="disabled">
        <legend class="w-full pb-2"><Statement :text="question.statement" class="font-medium" /></legend>
        <p v-if="question.type === 'multiple'" class="pb-1 text-sm text-ink-soft">
            {{ $t('Plusieurs réponses possibles') }}
        </p>
        <template v-if="question.type === 'true_false'">
            <label
                v-for="choice in [true, false]"
                :key="String(choice)"
                class="-mx-2 flex w-fit cursor-pointer items-start gap-3 rounded-sm px-2 py-1.5 pe-4"
                :class="answer?.value === choice ? 'marker' : 'hover:bg-tint'"
            >
                <input
                    type="radio"
                    class="mt-1.5 size-4 shrink-0 accent-pen-blue"
                    :name="name"
                    :checked="answer?.value === choice"
                    @change="answer = { value: choice }"
                />
                {{ choice ? $t('Vrai') : $t('Faux') }}
            </label>
        </template>
        <template v-else>
            <label
                v-for="choice in question.options?.choices"
                :key="choice.id"
                class="-mx-2 flex cursor-pointer items-start gap-3 rounded-sm px-2 py-1.5"
                :class="
                    answer?.choice === choice.id || answer?.choices?.includes(choice.id) ? 'marker' : 'hover:bg-tint'
                "
            >
                <input
                    v-if="question.type === 'single'"
                    type="radio"
                    class="mt-1.5 size-4 shrink-0 accent-pen-blue"
                    :name="name"
                    :checked="answer?.choice === choice.id"
                    @change="answer = { choice: choice.id }"
                />
                <input
                    v-else
                    type="checkbox"
                    class="mt-1.5 size-4 shrink-0 accent-pen-blue"
                    :checked="answer?.choices?.includes(choice.id) ?? false"
                    @change="toggleChoice(choice.id, ($event.target as HTMLInputElement).checked)"
                />
                <Statement :text="choice.text" class="min-w-0 flex-1" />
            </label>
        </template>
    </fieldset>

    <!-- Texte à trous -->
    <Statement v-else-if="question.type === 'cloze'" :text="question.statement" class="leading-loose font-medium">
        <template #blank="{ id }">
            <input
                :value="answer?.blanks?.[id] ?? ''"
                :disabled="disabled"
                :aria-label="$t('Trou :n', { n: id })"
                class="mx-1 inline-block w-40 max-w-full border-b-2 border-ink-soft bg-transparent px-1 leading-snug font-normal text-pen-blue outline-none focus:border-pen-blue"
                autocomplete="off"
                autocapitalize="off"
                spellcheck="false"
                maxlength="200"
                @input="setKey('blanks', id, ($event.target as HTMLInputElement).value)"
            />
        </template>
    </Statement>

    <!-- Associations -->
    <div v-else-if="question.type === 'matching'">
        <Statement :text="question.statement" class="pb-3 font-medium" />
        <div
            v-for="left in question.options?.left"
            :key="left.id"
            class="grid grid-cols-1 items-center gap-x-4 gap-y-1 border-t py-2 sm:grid-cols-2"
        >
            <span :id="`${name}-${left.id}`">{{ left.text }}</span>
            <NativeSelect
                :model-value="answer?.pairs?.[left.id] ?? ''"
                :disabled="disabled"
                :aria-labelledby="`${name}-${left.id}`"
                @update:model-value="setKey('pairs', left.id, String($event))"
            >
                <option value="">{{ $t('Choisir') }}</option>
                <option v-for="right in question.options?.right" :key="right.id" :value="right.id">
                    {{ right.text }}
                </option>
            </NativeSelect>
        </div>
    </div>

    <!-- Réponse rédigée -->
    <div v-else-if="question.type === 'open'">
        <Statement :text="question.statement" class="pb-3 font-medium" />
        <textarea
            :value="answer?.text ?? ''"
            :disabled="disabled"
            rows="6"
            maxlength="20000"
            :aria-label="$t('Votre réponse')"
            :placeholder="$t('Écrivez votre réponse')"
            class="field-sizing-content min-h-48 w-full border border-rule-strong seyes-faint bg-local px-3 py-0 leading-8 outline-none [--cell:2rem] focus:border-pen-blue"
            @input="setText('text', ($event.target as HTMLTextAreaElement).value)"
        />
        <p class="text-end text-sm text-ink-soft tabular">{{ $tn(words, ':count mot', ':count mots') }}</p>
    </div>

    <!-- Code -->
    <div v-else-if="question.type === 'code'">
        <Statement :text="question.statement" class="pb-3 font-medium" />
        <textarea
            :value="answer?.code ?? question.options?.starter ?? ''"
            :disabled="disabled"
            rows="8"
            maxlength="20000"
            dir="ltr"
            spellcheck="false"
            autocapitalize="off"
            :aria-label="$t('Votre code')"
            class="field-sizing-content min-h-48 w-full border border-rule-strong bg-tint px-3 py-2 font-mono text-[0.9375rem] leading-6 whitespace-pre outline-none focus:border-pen-blue"
            @input="setText('code', ($event.target as HTMLTextAreaElement).value)"
            @keydown.tab.exact.prevent="indent"
            @keydown.esc.stop="($event.target as HTMLTextAreaElement).blur()"
        />
        <p class="flex justify-between text-sm text-ink-soft">
            <span>{{ $t('Tab pour indenter, Échap pour sortir du champ') }}</span>
            <span class="uppercase">{{ question.options?.language }}</span>
        </p>
    </div>

    <!-- Dépôt de fichier -->
    <div v-else>
        <Statement :text="question.statement" class="pb-3 font-medium" />
        <div class="flex flex-wrap items-center gap-3 border border-dashed border-rule-strong p-4">
            <template v-if="answer?.name">
                <Paperclip class="size-5 text-pen-blue" aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate font-medium">{{ answer.name }}</span>
                <Button
                    v-if="!disabled"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="$t('Retirer le fichier')"
                    @click="answer = null"
                    ><X
                /></Button>
            </template>
            <span v-else class="min-w-0 flex-1 text-ink-soft">{{
                $t('PDF, DOCX, ZIP, image ou code source, 10 Mo au plus')
            }}</span>
            <Button
                v-if="!disabled"
                variant="outline"
                type="button"
                :disabled="isUploading"
                @click="fileInput?.click()"
            >
                {{ isUploading ? $t('Envoi…') : answer?.name ? $t('Remplacer') : $t('Choisir un fichier') }}
            </Button>
            <input
                ref="fileInput"
                type="file"
                class="sr-only"
                tabindex="-1"
                :aria-label="$t('Fichier de réponse')"
                @change="sendFile(($event.target as HTMLInputElement).files?.[0])"
            />
        </div>
        <p v-if="uploadError" role="alert" class="mt-1 text-sm text-pen-red">{{ uploadError }}</p>
    </div>
</template>
