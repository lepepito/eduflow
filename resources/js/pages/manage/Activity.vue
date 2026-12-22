<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { reactive, watch } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { formatDateTime } from '@/lib/format';
import type { Paginated } from '@/types';

const props = defineProps<{
    entries: Paginated<{
        id: number;
        label: string;
        details: string;
        user: string | null;
        ip_address: string | null;
        created_at: string;
    }>;
    filters: { q?: string | null; group?: string | null };
    groups: { value: string; label: string }[];
}>();
const filters = reactive({ q: props.filters.q ?? '', group: props.filters.group ?? '' });
watch(
    filters,
    useDebounceFn(
        () =>
            router.get(
                window.location.pathname,
                Object.fromEntries(Object.entries(filters).filter(([, value]) => value)),
                { preserveState: true, replace: true },
            ),
        300,
    ),
);
</script>

<template>
    <Head :title="$t('Journal')" />
    <PageHeader
        :title="$t('Journal')"
        :description="
            $t(
                'Tout ce qui touche aux notes, aux épreuves et aux comptes, dans l\'ordre. Aucune ligne ne peut être modifiée ni effacée.',
            )
        "
    />
    <div class="mb-5 flex flex-wrap gap-3">
        <Input
            v-model="filters.q"
            type="search"
            class="max-w-64"
            :placeholder="$t('Nom de la personne')"
            :aria-label="$t('Nom de la personne')"
        />
        <NativeSelect v-model="filters.group" class="w-56" :aria-label="$t('Type d\'action')"
            ><option value="">{{ $t('Toutes les actions') }}</option>
            <option v-for="group in groups" :key="group.value" :value="group.value">
                {{ $t(group.label) }}
            </option></NativeSelect
        >
    </div>
    <p v-if="entries.data.length === 0" class="py-6 text-ink-soft">{{ $t('Aucune action ne correspond.') }}</p>
    <ol v-else class="border-t border-rule-strong">
        <li
            v-for="entry in entries.data"
            :key="entry.id"
            class="grid grid-cols-1 gap-x-6 border-b py-2.5 sm:grid-cols-[9rem_minmax(0,1fr)_12rem]"
        >
            <span class="text-sm text-ink-soft tabular">{{ formatDateTime(entry.created_at) }}</span>
            <span
                ><span class="font-medium">{{ $t(entry.label) }}</span
                ><span v-if="entry.details" class="block text-sm text-ink-soft">{{ entry.details }}</span></span
            >
            <span class="text-sm sm:text-end">{{ entry.user ?? $t('Automatique') }}</span>
        </li>
    </ol>
    <Pagination :page="entries" />
</template>
