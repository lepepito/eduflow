<script setup lang="ts" generic="T extends string | number | null | undefined">
import { ChevronDown } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/** Liste déroulante native : clavier, lecteur d'écran et téléphone gérés par le navigateur. */
defineOptions({ inheritAttrs: false });
const props = defineProps<{ class?: HTMLAttributes['class'] }>();
const model = defineModel<T>();
</script>

<template>
    <span :class="cn('relative inline-flex w-full', props.class)">
        <select
            v-bind="$attrs"
            v-model="model"
            class="border-input focus-visible:border-ring focus-visible:ring-ring/40 bg-paper h-9 w-full appearance-none rounded-md border ps-3 pe-9 text-sm outline-none focus-visible:ring-[3px] disabled:opacity-60"
        >
            <slot />
        </select>
        <ChevronDown class="text-ink-soft pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2" aria-hidden="true" />
    </span>
</template>
