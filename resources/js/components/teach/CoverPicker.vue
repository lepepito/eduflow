<script setup lang="ts">
import CourseCover from '@/components/CourseCover.vue';

defineProps<{ covers: string[] }>();
const cover = defineModel<string>({ required: true });
</script>

<template>
    <fieldset>
        <legend class="mb-1.5 text-sm font-medium">{{ $t('Couverture') }}</legend>
        <div class="flex flex-wrap gap-2.5">
            <label
                v-for="name in covers"
                :key="name"
                class="cursor-pointer rounded-sm outline-2 outline-offset-2 outline-transparent has-checked:outline-ink has-focus-visible:outline-[var(--blue)]"
            >
                <input v-model="cover" type="radio" name="cover" :value="name" class="sr-only" :aria-label="$t(name)" />
                <CourseCover title="" :cover="name" size="sm" />
            </label>
        </div>
    </fieldset>
</template>
