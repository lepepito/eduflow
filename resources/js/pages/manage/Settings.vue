<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { DateFormat } from '@/lib/displayFormats';
import manage from '@/routes/manage';

const props = defineProps<{
    settings: {
        date_format: DateFormat;
        grade_scale: number;
        incident_retention_months: number;
        live_retention_months: number;
        notice_retention_months: number;
    };
}>();
const form = useForm({ ...props.settings });

// Le même exemple dans chaque format : on choisit ce que l'on verra.
const dates: { value: DateFormat; example: string }[] = [
    { value: 'text', example: '9 mars 2027' },
    { value: 'numeric', example: '09/03/2027' },
    { value: 'iso', example: '2027-03-09' },
];
const scales = [
    { value: 20, example: '14,5/20' },
    { value: 100, example: '72,5/100' },
    { value: 10, example: '7,25/10' },
];
const retentions = [
    {
        name: 'incident_retention_months',
        label: "Traces d'examen",
        hint: "Incidents et historique des enregistrements. Gardez-les au moins jusqu'à la fin des recours.",
        min: 3,
        max: 60,
    },
    {
        name: 'live_retention_months',
        label: 'Classes en direct',
        hint: 'Tableau et discussion. Les présences restent avec les notes.',
        min: 1,
        max: 60,
    },
    { name: 'notice_retention_months', label: 'Notifications', hint: 'Celles de la cloche.', min: 1, max: 24 },
] as const;
</script>

<template>
    <Head :title="$t('Réglages')" />
    <PageHeader :title="$t('Réglages de l\'établissement')" />

    <form
        class="grid max-w-3xl gap-12"
        @submit.prevent="form.submit(manage.settings.update(), { preserveScroll: true })"
    >
        <section>
            <SectionTitle
                :title="$t('Affichage')"
                :description="
                    $t('Les notes restent calculées sur 20. Seule leur présentation change, pour tout le monde.')
                "
            />
            <div class="grid gap-8 sm:grid-cols-2">
                <fieldset
                    v-for="group in [
                        { legend: $t('Dates'), name: 'date_format' as const, options: dates },
                        { legend: $t('Notes'), name: 'grade_scale' as const, options: scales },
                    ]"
                    :key="group.name"
                >
                    <legend class="mb-2 font-medium">{{ group.legend }}</legend>
                    <label
                        v-for="option in group.options"
                        :key="option.value"
                        class="flex cursor-pointer items-center gap-3 border border-b-0 border-rule-strong px-4 py-3 last:border-b has-checked:marker"
                    >
                        <input
                            v-model="form[group.name]"
                            type="radio"
                            :name="group.name"
                            :value="option.value"
                            class="size-4 accent-pen-blue"
                        />
                        <span class="tabular" dir="ltr">{{ option.example }}</span>
                    </label>
                </fieldset>
            </div>
        </section>

        <section>
            <SectionTitle
                :title="$t('Durées de conservation')"
                :description="
                    $t(
                        'Au-delà, les données sont effacées chaque nuit. Notes, rectifications et certificats sont toujours gardés.',
                    )
                "
            />
            <div class="grid gap-6">
                <Field
                    v-for="item in retentions"
                    :key="item.name"
                    :label="$t(item.label)"
                    :for="item.name"
                    :hint="$t(item.hint)"
                    :error="form.errors[item.name]"
                    ><span class="flex items-center gap-2"
                        ><Input
                            :id="item.name"
                            v-model.number="form[item.name]"
                            type="number"
                            :min="item.min"
                            :max="item.max"
                            required
                            class="w-24"
                        />{{ $t('mois') }}</span
                    ></Field
                >
            </div>
        </section>

        <Button type="submit" class="justify-self-start" :disabled="form.processing || !form.isDirty">{{
            $t('Enregistrer les réglages')
        }}</Button>
    </form>
</template>
