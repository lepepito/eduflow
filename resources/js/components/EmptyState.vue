<script setup lang="ts">
/** Page vide : des lignes à remplir, et ce qu'il faut faire pour commencer. */
defineProps<{ title: string; body?: string }>();
</script>

<template>
    <div class="seyes border-rule-strong border px-6 py-14 text-center">
        <div class="bg-paper mx-auto max-w-md px-6 py-5">
            <p class="text-lg font-bold">{{ title }}</p>
            <p v-if="body" class="text-ink-soft mt-1">{{ body }}</p>
            <div v-if="$slots.default" class="mt-4 flex justify-center gap-2"><slot /></div>
        </div>
    </div>
</template>
