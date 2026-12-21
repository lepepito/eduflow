<script setup lang="ts">
defineProps<{ message?: string }>();
</script>

<template>
    <p v-if="message" role="alert" class="text-pen-red text-sm">{{ message }}</p>
</template>
