<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, X } from '@lucide/vue';
import { computed, watch } from 'vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { formatNumber } from '@/lib/format';
import teach from '@/routes/teach';
import type { Choice, QuestionKind } from '@/types';

export type BankQuestion = {
    id: number;
    type: QuestionKind;
    type_label: string;
    theme: string;
    difficulty: number;
    points: number;
    weight: number;
    statement: string;
    options: { choices?: Choice[]; left?: Choice[]; right?: Choice[]; language?: string; starter?: string } | null;
    solution: {
        choice?: string;
        choices?: string[];
        value?: boolean;
        blanks?: Record<string, string[]>;
        pairs?: Record<string, string>;
    } | null;
    rubric: { label: string; points: number }[] | null;
    explanation: string | null;
    stats: { count: number; difficulty: number; discrimination: number | null } | null;
};

/** Formulaire d'une question. Un brouillon commun aux huit types est gardé quand on change de type. */
const props = defineProps<{
    bankId: number;
    question: BankQuestion | null;
    types: { value: QuestionKind; label: string; is_manual: boolean }[];
    themes: string[];
}>();
const emit = defineEmits<{ done: [] }>();

let counter = 0;
const key = () => `${Date.now().toString(36)}${counter++}`;
const source = props.question;

const form = useForm({
    type: source?.type ?? ('single' as QuestionKind),
    theme: source?.theme ?? '',
    difficulty: source?.difficulty ?? 2,
    weight: source?.weight ?? 1,
    points: source?.points ?? 1,
    statement: source?.statement ?? '',
    explanation: source?.explanation ?? '',
    choices: (source?.options?.choices ?? [1, 2, 3, 4].map(() => ({ id: key(), text: '' }))).map((choice) => ({
        ...choice,
        isRight: source?.solution?.choice === choice.id || (source?.solution?.choices?.includes(choice.id) ?? false),
    })),
    truth: source?.solution?.value ?? true,
    blanks: Object.fromEntries(
        Object.entries(source?.solution?.blanks ?? {}).map(([blank, accepted]) => [blank, accepted.join(' ; ')]),
    ) as Record<string, string>,
    pairs: (source?.options?.left ?? [1, 2, 3].map(() => ({ id: key(), text: '' }))).map((left) => {
        const right = source?.options?.right?.find((option) => option.id === source.solution?.pairs?.[left.id]);

        return { left, right: right ? { ...right } : { id: key(), text: '' } };
    }),
    language: source?.options?.language ?? '',
    starter: source?.options?.starter ?? '',
    rubric: source?.rubric?.map((line) => ({ ...line })) ?? [{ label: '', points: 1 }],
});

const isManual = computed(() => props.types.find((type) => type.value === form.type)?.is_manual ?? false);
const blankIds = computed(() => [...new Set([...form.statement.matchAll(/\[\[(\w+)\]\]/g)].map((match) => match[1]))]);
watch(blankIds, (ids) => ids.forEach((id) => (form.blanks[id] ??= '')), { immediate: true });
const markOnly = (index: number) => form.choices.forEach((choice, i) => (choice.isRight = i === index));

/** Forme attendue par le serveur : options et corrigé du seul type choisi. */
function payload(data: ReturnType<typeof form.data>) {
    const { choices, truth, blanks, pairs, language, starter, rubric, ...common } = data;
    const filled = choices.filter((choice) => choice.text.trim());
    const options = filled.map(({ id, text }) => ({ id, text }));

    switch (data.type) {
        case 'single':
            return {
                ...common,
                options: { choices: options },
                solution: { choice: filled.find((choice) => choice.isRight)?.id },
            };
        case 'multiple':
            return {
                ...common,
                options: { choices: options },
                solution: { choices: filled.filter((choice) => choice.isRight).map((choice) => choice.id) },
            };
        case 'true_false':
            return { ...common, solution: { value: truth } };
        case 'cloze':
            return {
                ...common,
                solution: {
                    blanks: Object.fromEntries(
                        blankIds.value.map((id) => [
                            id,
                            (blanks[id] ?? '')
                                .split(';')
                                .map((text) => text.trim())
                                .filter(Boolean),
                        ]),
                    ),
                },
            };
        case 'matching': {
            const rows = pairs.filter((pair) => pair.left.text.trim() && pair.right.text.trim());

            return {
                ...common,
                options: { left: rows.map((row) => row.left), right: rows.map((row) => row.right) },
                solution: { pairs: Object.fromEntries(rows.map((row) => [row.left.id, row.right.id])) },
            };
        }
        case 'code':
            return { ...common, options: { language, starter }, rubric };
        default:
            return { ...common, rubric };
    }
}

const submit = () =>
    form
        .transform(payload as never)
        .submit(
            source
                ? teach.banks.questions.update({ bank: props.bankId, question: source.id })
                : teach.banks.questions.store(props.bankId),
            { preserveScroll: true, onSuccess: () => emit('done') },
        );

const errors = computed(() => form.errors as Record<string, string | undefined>);
const otherErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([field]) => /^(options|solution|rubric)/.test(field))
        .map(([, message]) => message),
);
const levels = ['Facile', 'Moyenne', 'Difficile'];
</script>

<template>
    <form class="grid gap-6" @submit.prevent="submit">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_9rem]">
            <Field :label="$t('Type')" for="type" :error="errors.type"
                ><NativeSelect id="type" v-model="form.type"
                    ><option v-for="type in types" :key="type.value" :value="type.value">
                        {{ $t(type.label) }}
                    </option></NativeSelect
                ></Field
            >
            <Field :label="$t('Thème')" for="theme" :error="errors.theme"
                ><Input id="theme" v-model="form.theme" required maxlength="100" list="themes" /><datalist id="themes">
                    <option v-for="theme in themes" :key="theme" :value="theme" /></datalist
            ></Field>
            <Field :label="$t('Difficulté')" for="difficulty" :error="errors.difficulty"
                ><NativeSelect id="difficulty" v-model="form.difficulty"
                    ><option v-for="(level, index) in levels" :key="level" :value="index + 1">
                        {{ $t(level) }}
                    </option></NativeSelect
                ></Field
            >
        </div>

        <Field
            :label="$t('Énoncé')"
            for="statement"
            :hint="
                form.type === 'cloze'
                    ? $t('Écrivez [[1]], [[2]]… à la place des mots à trouver.')
                    : $t('`code` entre accents graves, ``` pour un bloc, $formule$ en LaTeX.')
            "
            :error="errors.statement"
        >
            <Textarea id="statement" v-model="form.statement" required class="min-h-24" />
        </Field>

        <fieldset v-if="form.type === 'single' || form.type === 'multiple'">
            <legend class="mb-2 text-sm font-medium">
                {{
                    form.type === 'single'
                        ? $t('Réponses : cochez la bonne')
                        : $t('Réponses : cochez toutes les bonnes')
                }}
            </legend>
            <div v-for="(choice, index) in form.choices" :key="choice.id" class="mb-2 flex items-center gap-3">
                <input
                    v-if="form.type === 'single'"
                    type="radio"
                    name="right"
                    class="size-4 accent-pen-green"
                    :checked="choice.isRight"
                    :aria-label="$t('Bonne réponse')"
                    @change="markOnly(index)"
                />
                <input
                    v-else
                    v-model="choice.isRight"
                    type="checkbox"
                    class="size-4 accent-pen-green"
                    :aria-label="$t('Bonne réponse')"
                />
                <Input v-model="choice.text" maxlength="1000" :aria-label="$t('Réponse :n', { n: index + 1 })" />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="form.choices.length <= 2"
                    :aria-label="$t('Retirer')"
                    @click="form.choices.splice(index, 1)"
                    ><X
                /></Button>
            </div>
            <Button
                v-if="form.choices.length < 10"
                type="button"
                variant="outline"
                size="sm"
                @click="form.choices.push({ id: key(), text: '', isRight: false })"
                ><Plus />{{ $t('Réponse') }}</Button
            >
        </fieldset>

        <fieldset v-else-if="form.type === 'true_false'" class="flex gap-6">
            <legend class="mb-2 text-sm font-medium">{{ $t("L'affirmation est") }}</legend>
            <label v-for="value in [true, false]" :key="String(value)" class="flex items-center gap-2"
                ><input
                    v-model="form.truth"
                    type="radio"
                    name="truth"
                    :value="value"
                    class="size-4 accent-pen-green"
                />{{ value ? $t('vraie') : $t('fausse') }}</label
            >
        </fieldset>

        <fieldset v-else-if="form.type === 'cloze' && blankIds.length" class="grid gap-3">
            <legend class="mb-2 text-sm font-medium">
                {{ $t('Réponses acceptées, séparées par un point-virgule') }}
            </legend>
            <label v-for="blank in blankIds" :key="blank" class="flex items-center gap-3"
                ><span class="w-10 shrink-0 font-mono text-sm" dir="ltr">[[{{ blank }}]]</span
                ><Input v-model="form.blanks[blank]"
            /></label>
        </fieldset>

        <fieldset v-else-if="form.type === 'matching'">
            <legend class="mb-2 text-sm font-medium">{{ $t('Paires à associer') }}</legend>
            <div v-for="(pair, index) in form.pairs" :key="pair.left.id" class="mb-2 flex items-center gap-2">
                <Input v-model="pair.left.text" :aria-label="$t('Élément de gauche :n', { n: index + 1 })" /><span
                    class="text-ink-soft"
                    aria-hidden="true"
                    >=</span
                ><Input v-model="pair.right.text" :aria-label="$t('Élément de droite :n', { n: index + 1 })" />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="form.pairs.length <= 2"
                    :aria-label="$t('Retirer')"
                    @click="form.pairs.splice(index, 1)"
                    ><X
                /></Button>
            </div>
            <Button
                v-if="form.pairs.length < 10"
                type="button"
                variant="outline"
                size="sm"
                @click="form.pairs.push({ left: { id: key(), text: '' }, right: { id: key(), text: '' } })"
                ><Plus />{{ $t('Paire') }}</Button
            >
        </fieldset>

        <div v-if="form.type === 'code'" class="grid gap-4">
            <Field :label="$t('Langage')" for="language"
                ><Input id="language" v-model="form.language" maxlength="30" class="max-w-48" dir="ltr"
            /></Field>
            <Field :label="$t('Code de départ')" for="starter"
                ><Textarea id="starter" v-model="form.starter" class="font-mono" dir="ltr"
            /></Field>
        </div>

        <fieldset v-if="isManual">
            <legend class="mb-2 text-sm font-medium">
                {{
                    $t('Barème : :total points', {
                        total: formatNumber(
                            form.rubric.reduce((sum, line) => sum + (Number(line.points) || 0), 0),
                            2,
                        ),
                    })
                }}
            </legend>
            <div v-for="(line, index) in form.rubric" :key="index" class="mb-2 flex items-center gap-2">
                <Input
                    v-model="line.label"
                    required
                    maxlength="200"
                    :placeholder="$t('Critère')"
                    :aria-label="$t('Critère :n', { n: index + 1 })"
                />
                <Input
                    v-model.number="line.points"
                    type="number"
                    min="0.25"
                    max="100"
                    step="0.25"
                    class="w-24"
                    :aria-label="$t('Points du critère :n', { n: index + 1 })"
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="form.rubric.length <= 1"
                    :aria-label="$t('Retirer')"
                    @click="form.rubric.splice(index, 1)"
                    ><X
                /></Button>
            </div>
            <Button
                v-if="form.rubric.length < 10"
                type="button"
                variant="outline"
                size="sm"
                @click="form.rubric.push({ label: '', points: 1 })"
                ><Plus />{{ $t('Critère') }}</Button
            >
        </fieldset>

        <ul v-if="otherErrors.length" class="text-sm text-pen-red" role="alert">
            <li v-for="message in otherErrors" :key="message">{{ message }}</li>
        </ul>

        <Field
            :label="$t('Explication')"
            for="explanation"
            :hint="isManual ? $t('Éléments de réponse, montrés aux correcteurs.') : $t('Montrée avec le corrigé.')"
            :error="errors.explanation"
            ><Textarea id="explanation" v-model="form.explanation" class="min-h-16"
        /></Field>

        <div class="flex flex-wrap items-end gap-4">
            <Field v-if="!isManual" :label="$t('Points')" for="points" :error="errors.points"
                ><Input
                    id="points"
                    v-model.number="form.points"
                    type="number"
                    min="0.25"
                    max="100"
                    step="0.25"
                    class="w-24"
            /></Field>
            <Field :label="$t('Poids au tirage')" for="weight" :error="errors.weight"
                ><Input id="weight" v-model.number="form.weight" type="number" min="1" max="10" class="w-24"
            /></Field>
            <Button type="submit" class="ms-auto" :disabled="form.processing">{{
                source ? $t('Enregistrer la question') : $t('Ajouter la question')
            }}</Button>
        </div>
    </form>
</template>
