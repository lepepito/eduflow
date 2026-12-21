<script setup lang="ts">
import { TabsList, TabsRoot, TabsTrigger } from 'reka-ui';

defineProps<{ items: { value: string; label: string; count?: number }[] }>();
const model = defineModel<string>();
</script>

<template>
    <TabsRoot v-model="model">
        <TabsList class="border-rule-strong flex gap-6 overflow-x-auto border-b">
            <TabsTrigger
                v-for="item in items"
                :key="item.value"
                :value="item.value"
                class="text-ink-soft data-[state=active]:text-ink data-[state=active]:border-pen-blue -mb-px border-b-[3px] border-transparent pb-2.5 font-medium whitespace-nowrap"
            >
                {{ item.label }}
                <span v-if="item.count !== undefined" class="text-ink-soft tabular ms-1">{{ item.count }}</span>
            </TabsTrigger>
        </TabsList>
        <slot />
    </TabsRoot>
</template>
