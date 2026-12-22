<script setup lang="ts">
/** Un chiffre clé et ce qu'il mesure. */
defineProps<{ label: string; value: string; detail?: string }>();
</script>

<template>
    <div class="border-rule-strong border-t py-3">
        <p class="text-ink-soft text-sm">{{ label }}</p>
        <p class="mt-0.5 text-2xl leading-tight font-bold sm:text-3xl">{{ value }}</p>
        <p v-if="detail || $slots.default" class="text-ink-soft mt-0.5 text-sm"><slot>{{ detail }}</slot></p>
    </div>
</template>
