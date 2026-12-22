<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';

defineProps<{
    title: string;
    description?: string;
    back?: { label: string; href: NonNullable<InertiaLinkProps['href']> };
}>();
</script>

<template>
    <header class="mb-8">
        <Link
            v-if="back"
            :href="back.href"
            class="mb-3 inline-flex items-center gap-1.5 text-sm text-ink-soft hover:text-pen-blue"
        >
            <ArrowLeft class="size-4 rtl:rotate-180" aria-hidden="true" />
            {{ back.label }}
        </Link>
        <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
            <div class="min-w-0 flex-1 basis-80">
                <h1 class="text-3xl leading-tight font-bold tracking-tight"><bdi>{{ title }}</bdi></h1>
                <p v-if="description" class="mt-1.5 max-w-[65ch] text-ink-soft"><bdi>{{ description }}</bdi></p>
                <slot name="meta" />
            </div>
            <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
                <slot name="actions" />
            </div>
        </div>
    </header>
</template>
