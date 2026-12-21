<script setup lang="ts">
withDefaults(defineProps<{ value: number; label?: string; tone?: 'blue' | 'green' | 'red' }>(), { tone: 'blue', label: undefined });
</script>

<template>
    <div
        role="progressbar"
        :aria-valuenow="value"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="label ?? $t('Progression')"
        class="bg-rule h-1.5 w-full overflow-hidden rounded-full"
    >
        <div
            class="h-full rounded-full transition-[width] duration-500"
            :class="{ 'bg-pen-blue': tone === 'blue', 'bg-pen-green': tone === 'green', 'bg-pen-red': tone === 'red' }"
            :style="{ width: `${Math.min(100, Math.max(0, value))}%` }"
        />
    </div>
</template>
