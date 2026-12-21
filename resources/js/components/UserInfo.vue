<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';

defineProps<{ name: string; detail?: string | null }>();
const { getInitials } = useInitials();
</script>

<template>
    <Avatar class="size-8 rounded-full">
        <AvatarFallback class="bg-pen-blue text-primary-foreground rounded-full text-xs font-bold">{{ getInitials(name) }}</AvatarFallback>
    </Avatar>
    <span class="grid min-w-0 flex-1 text-start text-sm leading-tight">
        <span class="truncate font-medium">{{ name }}</span>
        <span v-if="detail" class="text-ink-soft truncate text-xs">{{ detail }}</span>
    </span>
</template>
