<script setup lang="ts">
/** Titre d'une partie de page. Le lien facultatif se place en face. */
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
        <div>
            <h2 class="text-xl font-bold">{{ title }}</h2>
            <p v-if="description" class="text-ink-soft mt-0.5 max-w-[65ch]">{{ description }}</p>
        </div>
        <slot />
    </div>
</template>
