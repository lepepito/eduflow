<script setup lang="ts">
defineProps<{ message?: string }>();
</script>

<template>
    <p v-if="message" role="alert" class="text-sm text-pen-red">{{ message }}</p>
</template>
