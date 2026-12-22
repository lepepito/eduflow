<script setup lang="ts">
/** Page vide : des lignes à remplir, et ce qu'il faut faire pour commencer. */
defineProps<{ title: string; body?: string }>();
</script>

<template>
    <div class="border border-rule-strong seyes px-6 py-14 text-center">
        <div class="mx-auto max-w-md bg-paper px-6 py-5">
            <p class="text-lg font-bold">{{ title }}</p>
            <p v-if="body" class="mt-1 text-ink-soft">{{ body }}</p>
            <div v-if="$slots.default" class="mt-4 flex justify-center gap-2"><slot /></div>
        </div>
    </div>
</template>
