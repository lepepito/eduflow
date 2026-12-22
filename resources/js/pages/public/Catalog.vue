<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { reactive, watch } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import CourseTile from '@/components/CourseTile.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { formatMoney } from '@/lib/format';
import { index, show } from '@/routes/catalog';
import checkout from '@/routes/checkout';
import type { CourseCard } from '@/types';

const props = defineProps<{
    courses: CourseCard[];
    subjects: string[];
    filters: { q?: string | null; subject?: string | null; price?: string | null };
    programs: {
        title: string;
        description: string | null;
        semesters: { number: number; courses: Pick<CourseCard, 'slug' | 'title' | 'code' | 'cover'>[] }[];
    }[];
    offers: {
        id: number;
        kind: string;
        title: string;
        description: string | null;
        price_cents: number;
        interval: 'month' | 'year' | null;
        courses: string[];
    }[];
}>();

const filters = reactive({
    q: props.filters.q ?? '',
    subject: props.filters.subject ?? '',
    price: props.filters.price ?? '',
});
const isFiltered = () => filters.q !== '' || filters.subject !== '' || filters.price !== '';

const apply = useDebounceFn(() => {
    const query = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
    router.get(index.url(), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['courses', 'filters'],
    });
}, 250);
watch(filters, apply);

const reset = () => Object.assign(filters, { q: '', subject: '', price: '' });
</script>

<template>
    <Head :title="$t('Catalogue')" />
    <div class="mx-auto max-w-6xl px-4 py-10 sm:px-8">
        <PageHeader :title="$t('Catalogue')" />

        <form
            role="search"
            class="mb-10 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_14rem_11rem]"
            @submit.prevent
        >
            <div class="relative">
                <Search
                    class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft"
                    aria-hidden="true"
                />
                <Input
                    v-model="filters.q"
                    type="search"
                    class="ps-9"
                    :placeholder="$t('Chercher un cours')"
                    :aria-label="$t('Chercher un cours')"
                />
            </div>
            <NativeSelect v-model="filters.subject" :aria-label="$t('Matière')">
                <option value="">{{ $t('Toutes les matières') }}</option>
                <option v-for="subject in subjects" :key="subject" :value="subject">{{ subject }}</option>
            </NativeSelect>
            <NativeSelect v-model="filters.price" :aria-label="$t('Prix')">
                <option value="">{{ $t('Tous les prix') }}</option>
                <option value="free">{{ $t('Gratuits') }}</option>
                <option value="paid">{{ $t('Payants') }}</option>
            </NativeSelect>
        </form>

        <EmptyState
            v-if="courses.length === 0"
            :title="$t('Aucun cours ne correspond')"
            :body="$t('Essayez un autre mot, ou retirez un filtre.')"
        >
            <Button variant="outline" @click="reset">{{ $t('Effacer les filtres') }}</Button>
        </EmptyState>
        <div v-else class="grid grid-cols-2 gap-x-6 gap-y-10 sm:grid-cols-3 lg:grid-cols-4">
            <CourseTile v-for="course in courses" :key="course.slug" :course="course" :href="show(course.slug)" />
        </div>

        <template v-if="!isFiltered()">
            <section v-for="program in programs" :key="program.title" class="mt-20">
                <SectionTitle :title="program.title" :description="program.description ?? undefined" />
                <div class="grid grid-cols-1 gap-x-10 gap-y-6 sm:grid-cols-2">
                    <div v-for="semester in program.semesters" :key="semester.number">
                        <h3 class="border-b border-rule-strong pb-1.5 font-bold">
                            {{ $t('Semestre :n', { n: semester.number }) }}
                        </h3>
                        <ul>
                            <li v-for="course in semester.courses" :key="course.slug" class="border-b last:border-b-0">
                                <Link
                                    :href="show(course.slug)"
                                    class="flex items-center gap-3 py-2.5 hover:text-pen-blue"
                                >
                                    <CourseCover :title="course.title" :cover="course.cover" size="sm" />
                                    <span class="min-w-0 flex-1">{{ course.title }}</span>
                                    <span class="text-sm text-ink-soft">{{ course.code }}</span>
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <section v-if="offers.length" class="mt-20">
                <SectionTitle :title="$t('Packs et abonnements')" />
                <ul
                    class="grid grid-cols-1 border-y border-rule-strong md:grid-cols-3 md:divide-x rtl:md:divide-x-reverse"
                >
                    <li
                        v-for="offer in offers"
                        :key="offer.id"
                        class="flex flex-col border-b py-6 last:border-b-0 md:border-b-0 md:px-6 md:first:ps-0 md:last:pe-0"
                    >
                        <h3 class="text-lg font-bold">{{ offer.title }}</h3>
                        <p class="mt-1 text-2xl font-bold">
                            {{ formatMoney(offer.price_cents) }}
                            <span v-if="offer.interval" class="text-base font-normal text-ink-soft">{{
                                offer.interval === 'month' ? $t('par mois') : $t('par an')
                            }}</span>
                        </p>
                        <p dir="auto" class="mt-2 text-ink-soft">{{ offer.description }}</p>
                        <p class="mt-2 text-sm">{{ $join(...offer.courses) }}</p>
                        <Button variant="outline" class="mt-5 self-start" as-child
                            ><Link :href="checkout.offer(offer.id)">{{ $t('Choisir') }}</Link></Button
                        >
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
