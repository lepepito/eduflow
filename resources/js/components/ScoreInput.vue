<script setup lang="ts">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import { displayFormats, outOf } from '@/lib/displayFormats';

/** Saisie d'une note dans l'échelle de l'établissement. La valeur du modèle reste sur 20. */
defineOptions({ inheritAttrs: false });
withDefaults(defineProps<{ step?: number }>(), { step: 0.5 });
const model = defineModel<number | string | null>({ required: true });

const ratio = displayFormats().scale / 20;
const shown = computed({
    get: () => (model.value === null || model.value === '' ? '' : Math.round(Number(model.value) * ratio * 100) / 100),
    set: (value: number | string) => (model.value = value === '' ? '' : Number(value) / ratio),
});
</script>

<template>
    <span class="inline-flex items-center gap-2" dir="ltr">
        <Input v-bind="$attrs" v-model="shown" type="number" min="0" :max="20 * ratio" :step="step" class="w-28" />{{
            outOf()
        }}
    </span>
</template>
