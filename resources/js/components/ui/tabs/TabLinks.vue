<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { useCurrentUrl } from '@/composables/useCurrentUrl';

/** Onglets dont chacun est une page : l'adresse change, le retour arrière fonctionne. */
defineProps<{
    items: { label: string; href: NonNullable<InertiaLinkProps['href']>; count?: number }[];
}>();
const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <nav class="border-rule-strong flex gap-6 overflow-x-auto border-b">
        <Link
            v-for="item in items"
            :key="item.label"
            :href="item.href"
            :aria-current="isCurrentUrl(item.href) ? 'page' : undefined"
            class="text-ink-soft aria-[current=page]:text-ink aria-[current=page]:border-pen-blue hover:text-ink -mb-px border-b-[3px] border-transparent pb-2.5 font-medium whitespace-nowrap"
        >
            {{ item.label }}
            <span v-if="item.count !== undefined" class="text-ink-soft tabular ms-1">{{ item.count }}</span>
        </Link>
    </nav>
</template>
