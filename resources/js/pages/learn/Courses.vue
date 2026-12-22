<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import EnrollmentTile from '@/components/learn/EnrollmentTile.vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as catalog } from '@/routes/catalog';
import learn from '@/routes/learn';
import type { EnrollmentCard } from '@/types';

const props = defineProps<{ enrollments: EnrollmentCard[] }>();
const groups = computed(() =>
    [
        { title: 'En cours', items: props.enrollments.filter((e) => e.status === 'active') },
        { title: "En liste d'attente", items: props.enrollments.filter((e) => e.status === 'waitlisted') },
        { title: 'Terminés', items: props.enrollments.filter((e) => e.status === 'completed') },
    ].filter((group) => group.items.length > 0),
);
const code = useForm({ code: '' });
</script>

<template>
    <Head :title="$t('Mes cours')" />
    <PageHeader :title="$t('Mes cours')">
        <template #actions
            ><Button variant="outline" as-child
                ><Link :href="catalog()">{{ $t('Voir le catalogue') }}</Link></Button
            ></template
        >
    </PageHeader>

    <EmptyState
        v-if="groups.length === 0"
        :title="$t('Vous ne suivez encore aucun cours')"
        :body="$t('Choisissez-en un dans le catalogue, ou entrez un code d\'accès ci-dessous.')"
    />
    <section v-for="group in groups" :key="group.title" class="mb-14">
        <SectionTitle :title="$t(group.title)" />
        <div class="grid grid-cols-2 gap-x-6 gap-y-8 sm:grid-cols-3 lg:grid-cols-5">
            <EnrollmentTile v-for="enrollment in group.items" :key="enrollment.course.slug" :enrollment="enrollment" />
        </div>
    </section>

    <section class="mt-12 max-w-md border-t pt-8">
        <form @submit.prevent="code.submit(learn.codes.redeem())">
            <Field
                :label="$t('J\'ai un code d\'accès')"
                for="code"
                :hint="$t('Il est donné par votre formateur ou votre établissement.')"
                :error="code.errors.code"
            >
                <div class="flex gap-2">
                    <Input
                        id="code"
                        v-model="code.code"
                        name="code"
                        required
                        maxlength="20"
                        class="uppercase"
                        dir="ltr"
                        autocomplete="off"
                    />
                    <Button type="submit" :disabled="code.processing">{{ $t("S'inscrire") }}</Button>
                </div>
            </Field>
        </form>
    </section>
</template>
