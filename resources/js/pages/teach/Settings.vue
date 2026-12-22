<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus, X } from '@lucide/vue';
import { computed } from 'vue';
import Field from '@/components/Field.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import type { CourseHeader } from '@/components/teach/CourseShell.vue';
import CourseShell from '@/components/teach/CourseShell.vue';
import CoverPicker from '@/components/teach/CoverPicker.vue';
import RewardSettings from '@/components/teach/RewardSettings.vue';
import ScoreInput from '@/components/ScoreInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n';
import teach from '@/routes/teach';

type Component = { kind: 'evaluation' | 'participation'; evaluation_id: number | null; label: string; weight: number };
const props = defineProps<{
    course: CourseHeader;
    settings: {
        title: string;
        code: string;
        summary: string | null;
        subject: string | null;
        cover: string;
        hours: number;
        capacity: number | null;
        price_cents: number;
        is_listed: boolean;
        pass_mark: number;
        assessment_mode: 'jury' | 'automatic';
    };
    covers: string[];
    components: Component[];
    evaluations: { id: number; title: string; kind: string }[];
    formula_locked: boolean;
    rewards: InstanceType<typeof RewardSettings>['$props']['rewards'];
}>();

const form = useForm({ ...props.settings });
const price = computed({
    get: () => form.price_cents / 100,
    set: (value: number) => (form.price_cents = Math.round((value || 0) * 100)),
});
const capacity = computed({
    get: () => form.capacity ?? '',
    set: (value: number | string) => (form.capacity = value === '' ? null : Number(value)),
});

const formula = useForm<{ components: Component[] }>({
    components: props.components.map((component) => ({ ...component })),
});
const total = computed(() => formula.components.reduce((sum, component) => sum + (Number(component.weight) || 0), 0));
const add = (kind: Component['kind']) =>
    formula.components.push({
        kind,
        evaluation_id: null,
        label: kind === 'participation' ? t('Participation') : '',
        weight: 1,
    });
const pick = (component: Component, id: number) => {
    component.evaluation_id = id;
    component.label = props.evaluations.find((evaluation) => evaluation.id === id)?.title ?? '';
};
</script>

<template>
    <Head :title="$t('Réglages : :course', { course: course.title })" />
    <CourseShell :course="course" />

    <form
        class="grid max-w-3xl gap-6"
        @submit.prevent="form.submit(teach.courses.update(course.slug), { preserveScroll: true })"
    >
        <div class="grid grid-cols-1 gap-6 sm:grid-cols-[minmax(0,1fr)_10rem]">
            <Field :label="$t('Titre')" for="title" :error="form.errors.title"
                ><Input id="title" v-model="form.title" required maxlength="150"
            /></Field>
            <Field :label="$t('Code')" for="code" :error="form.errors.code"
                ><Input id="code" v-model="form.code" required maxlength="20" dir="ltr"
            /></Field>
        </div>
        <Field :label="$t('Résumé')" for="summary" :hint="$t('Affiché dans le catalogue.')" :error="form.errors.summary"
            ><Textarea id="summary" v-model="form.summary" maxlength="1000"
        /></Field>
        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
            <Field :label="$t('Matière')" for="subject" :error="form.errors.subject"
                ><Input
                    id="subject"
                    :model-value="form.subject ?? ''"
                    maxlength="100"
                    @update:model-value="form.subject = String($event)"
            /></Field>
            <Field :label="$t('Volume horaire (heures)')" for="hours" :error="form.errors.hours"
                ><Input id="hours" v-model.number="form.hours" type="number" min="0"
            /></Field>
            <Field
                :label="$t('Nombre de places')"
                for="capacity"
                :hint="$t('Vide : sans limite. Une fois plein, une liste d\'attente s\'ouvre.')"
                :error="form.errors.capacity"
                ><Input id="capacity" v-model="capacity" type="number" min="1"
            /></Field>
            <Field :label="$t('Prix (MAD)')" for="price" :hint="$t('0 : gratuit.')" :error="form.errors.price_cents"
                ><Input id="price" v-model.number="price" type="number" min="0" step="0.01"
            /></Field>
            <Field :label="$t('Moyenne pour réussir')" for="pass_mark" :error="form.errors.pass_mark"
                ><ScoreInput id="pass_mark" v-model="form.pass_mark"
            /></Field>
            <Field :label="$t('Délivrance du certificat')" for="mode" :error="form.errors.assessment_mode">
                <NativeSelect id="mode" v-model="form.assessment_mode">
                    <option value="jury">{{ $t('Après validation du jury') }}</option>
                    <option value="automatic">{{ $t('Automatique, dès que la moyenne est atteinte') }}</option>
                </NativeSelect>
            </Field>
        </div>
        <CoverPicker v-model="form.cover" :covers="covers" />
        <label class="flex items-center gap-3"
            ><Switch v-model="form.is_listed" />{{ $t('Visible dans le catalogue') }}</label
        >
        <Button type="submit" class="justify-self-start" :disabled="form.processing || !form.isDirty">{{
            $t('Enregistrer les réglages')
        }}</Button>
    </form>

    <section class="mt-14 max-w-3xl">
        <SectionTitle
            :title="$t('Note finale')"
            :description="$t('Moyenne pondérée. La participation vaut la part du cours terminée.')"
        />
        <p v-if="formula_locked" class="bg-tint px-4 py-3">
            {{ $t('Des notes finales sont déjà publiées avec cette formule : elle ne change plus.') }}
        </p>
        <form @submit.prevent="formula.submit(teach.courses.formula(course.slug), { preserveScroll: true })">
            <fieldset :disabled="formula_locked">
                <ul class="border-t border-rule-strong">
                    <li
                        v-for="(component, index) in formula.components"
                        :key="index"
                        class="flex flex-wrap items-center gap-3 border-b py-3"
                    >
                        <NativeSelect
                            v-if="component.kind === 'evaluation'"
                            class="min-w-56 flex-1"
                            :model-value="component.evaluation_id ?? ''"
                            :aria-label="$t('Évaluation')"
                            @update:model-value="pick(component, Number($event))"
                        >
                            <option value="" disabled>{{ $t('Choisir une évaluation') }}</option>
                            <option v-for="evaluation in evaluations" :key="evaluation.id" :value="evaluation.id">
                                {{ evaluation.title }}
                            </option>
                        </NativeSelect>
                        <span v-else class="min-w-56 flex-1">{{ $t('Participation') }}</span>
                        <label class="flex items-center gap-2 text-sm"
                            >{{ $t('Poids')
                            }}<Input
                                v-model.number="component.weight"
                                type="number"
                                min="0.5"
                                max="100"
                                step="0.5"
                                class="w-20"
                        /></label>
                        <span class="w-14 text-end text-ink-soft tabular"
                            >{{ total ? formatNumber((component.weight / total) * 100) : 0 }} %</span
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="$t('Retirer')"
                            @click="formula.components.splice(index, 1)"
                            ><X
                        /></Button>
                    </li>
                </ul>
                <div v-if="!formula_locked" class="mt-3 flex flex-wrap gap-2">
                    <Button type="button" variant="outline" size="sm" @click="add('evaluation')"
                        ><Plus />{{ $t('Évaluation') }}</Button
                    >
                    <Button
                        v-if="!formula.components.some((component) => component.kind === 'participation')"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="add('participation')"
                        ><Plus />{{ $t('Participation') }}</Button
                    >
                    <Button
                        type="submit"
                        size="sm"
                        class="ms-auto"
                        :disabled="formula.processing || !formula.isDirty"
                        >{{ $t('Enregistrer la formule') }}</Button
                    >
                </div>
                <p v-if="Object.keys(formula.errors).length" class="mt-2 text-sm text-pen-red">
                    {{ $t("Chaque ligne a besoin d'une évaluation et d'un poids.") }}
                </p>
            </fieldset>
        </form>
    </section>

    <RewardSettings :course="course.slug" :rewards="rewards" />
</template>
