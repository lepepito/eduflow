<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

/** Un champ de formulaire : étiquette, aide et message d'erreur. */
defineProps<{ label: string; for?: string; hint?: string; error?: string }>();
</script>

<template>
    <div class="grid content-start gap-1.5">
        <Label :for="$props.for">{{ label }}</Label>
        <slot />
        <p v-if="hint && !error" class="text-ink-soft text-sm">{{ hint }}</p>
        <InputError :message="error" />
    </div>
</template>
