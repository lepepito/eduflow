<script setup lang="ts">
import type { BadgeLook } from '@/lib/badges';
import { BADGE_ICONS } from '@/lib/badges';

/** Un badge : le tampon encreur du maître. Tant qu'il n'est pas obtenu, seul son contour est tracé. */
defineProps<{ badge: BadgeLook; isEarned: boolean }>();
</script>

<template>
    <span
        class="relative inline-flex size-16 shrink-0 items-center justify-center rounded-full"
        :class="[
            isEarned ? '-rotate-6 border-3 border-double' : 'border-2 border-dashed border-rule-strong text-ink-soft',
            isEarned && {
                'border-pen-blue text-pen-blue': badge.tone === 'blue',
                'border-pen-green text-pen-green': badge.tone === 'green',
                'border-pen-red text-pen-red': badge.tone === 'red',
                'border-pen-amber text-pen-amber': badge.tone === 'amber',
            },
        ]"
        aria-hidden="true"
    >
        <span
            v-if="isEarned"
            class="absolute inset-1 rounded-full"
            :class="{
                'bg-pen-blue-soft': badge.tone === 'blue',
                'bg-pen-green-soft': badge.tone === 'green',
                'bg-pen-red-soft': badge.tone === 'red',
                'bg-pen-amber-soft': badge.tone === 'amber',
            }"
        />
        <component :is="BADGE_ICONS[badge.icon]" class="relative size-7" :class="{ 'opacity-50': !isEarned }" />
    </span>
</template>
