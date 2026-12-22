<script setup lang="ts">
/** Une ligne de copie : la marge à gauche du trait rouge, le contenu à droite. */
</script>

<template>
    <div class="grid grid-cols-[3.5rem_minmax(0,1fr)] sm:grid-cols-[6rem_minmax(0,1fr)]">
        <div class="border-e-2 border-margin px-1 text-center sm:px-2"><slot name="margin" /></div>
        <div class="min-w-0 px-4 sm:px-7"><slot /></div>
    </div>
</template>
