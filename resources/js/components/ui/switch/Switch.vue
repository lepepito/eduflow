<script setup lang="ts">
import { SwitchRoot, SwitchThumb } from 'reka-ui';

const model = defineModel<boolean>();
</script>

<template>
    <SwitchRoot
        v-model="model"
        data-slot="switch"
        class="data-[state=checked]:bg-primary data-[state=unchecked]:bg-rule-strong inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors disabled:opacity-50"
    >
        <SwitchThumb
            class="pointer-events-none block size-4 rounded-full bg-white shadow-sm transition-transform data-[state=checked]:translate-x-[18px] data-[state=unchecked]:translate-x-0.5 rtl:data-[state=checked]:-translate-x-[18px] rtl:data-[state=unchecked]:-translate-x-0.5"
        />
    </SwitchRoot>
</template>
