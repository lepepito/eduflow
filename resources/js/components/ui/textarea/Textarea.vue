<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{ class?: HTMLAttributes['class'] }>();
const model = defineModel<string | null>();
</script>

<template>
    <textarea
        v-model="model"
        data-slot="textarea"
        :class="
            cn(
                'border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/40 aria-invalid:border-destructive bg-paper flex field-sizing-content min-h-20 w-full rounded-md border px-3 py-2 text-base outline-none focus-visible:ring-[3px] disabled:opacity-60 md:text-sm',
                props.class,
            )
        "
    />
</template>
