<script setup lang="ts">
import { computed } from 'vue';
import { outOf } from '@/lib/displayFormats';
import { formatScore } from '@/lib/format';

/** Une note écrite à la main par le correcteur : rouge sous la moyenne, verte au-dessus. */
const props = withDefaults(defineProps<{ value: number | null; pass?: number; size?: 'md' | 'lg' }>(), {
    pass: 10,
    size: 'md',
});
const passed = computed(() => props.value !== null && props.value >= props.pass);
</script>

<template>
    <span
        dir="ltr"
        class="inline-flex items-baseline hand whitespace-nowrap"
        :class="[passed ? 'text-pen-green' : 'text-pen-red', size === 'lg' ? 'text-4xl' : 'text-lg']"
    >
        {{ formatScore(value) }}<span class="text-[0.6em]">{{ outOf() }}</span>
    </span>
</template>
