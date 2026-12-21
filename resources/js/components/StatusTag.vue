<script setup lang="ts">
/** État d'un objet, dans la couleur de stylo qui lui correspond. */
withDefaults(defineProps<{ tone?: 'blue' | 'green' | 'red' | 'amber' | 'neutral' }>(), { tone: 'neutral' });
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-sm px-1.5 py-0.5 text-[0.8125rem] leading-snug font-medium whitespace-nowrap [&_svg]:size-3.5"
        :class="{
            'bg-pen-blue-soft text-pen-blue': tone === 'blue',
            'bg-pen-green-soft text-pen-green': tone === 'green',
            'bg-pen-red-soft text-pen-red': tone === 'red',
            'bg-pen-amber-soft text-pen-amber': tone === 'amber',
            'bg-tint text-ink-soft': tone === 'neutral',
        }"
    >
        <slot />
    </span>
</template>
