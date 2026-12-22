<script setup lang="ts">
import { Check, CloudOff } from '@lucide/vue';
import { formatClock } from '@/lib/format';
import type { Seat } from '@/proctor/useRoom';

/** Une table de la salle : qui s'y trouve, où il en est, et ce qui s'y est passé. */
defineProps<{
    seat: Seat;
    isOffline: boolean;
    offlineFor: number;
    remaining: number | null;
    isFlashing: boolean;
    isSelected: boolean;
}>();
</script>

<template>
    <button
        type="button"
        class="flex h-full w-full flex-col border-2 bg-paper px-3 pt-2 pb-2.5 text-start"
        :class="[
            seat.status !== 'in_progress'
                ? 'border-pen-green bg-pen-green-soft'
                : isOffline
                  ? 'border-dashed border-pen-red'
                  : 'border-rule-strong hover:border-pen-blue',
            { 'flash-red': isFlashing, 'outline-3 outline-offset-2 outline-ink': isSelected },
        ]"
        :aria-pressed="isSelected"
    >
        <span class="flex w-full items-center justify-between gap-2">
            <span class="text-xs text-ink-soft tabular">{{ seat.seat }}</span>
            <span
                v-if="seat.incidents.length"
                class="flex h-5 min-w-5 items-center justify-center rounded-full bg-pen-red px-1 text-xs font-bold text-primary-foreground tabular"
                :aria-label="$tn(seat.incidents.length, ':count incident', ':count incidents')"
                >{{ seat.incidents.length }}</span
            >
        </span>
        <span class="mt-0.5 line-clamp-2 min-h-[2.6em] text-sm leading-[1.3] font-bold">{{ seat.name }}</span>
        <span class="mt-auto w-full pt-1.5 text-xs">
            <span v-if="seat.status !== 'in_progress'" class="flex items-center gap-1 font-medium text-pen-green"
                ><Check class="size-3.5 stroke-3" aria-hidden="true" />{{ $t('Remise') }}</span
            >
            <span v-else-if="isOffline" class="flex items-center gap-1 font-medium text-pen-red"
                ><CloudOff class="size-3.5" aria-hidden="true" />{{ $t('Hors ligne') }}
                <span class="tabular" dir="ltr">{{ formatClock(offlineFor) }}</span></span
            >
            <span v-else class="flex justify-between text-ink-soft tabular"
                ><span>{{ seat.answered }}/{{ seat.total }}</span
                ><span v-if="remaining !== null" dir="ltr" :class="{ 'font-bold text-pen-red': remaining <= 300 }">{{
                    formatClock(remaining)
                }}</span></span
            >
            <span class="mt-1.5 block h-1 w-full bg-rule"
                ><span
                    class="block h-full transition-[width] duration-500"
                    :class="seat.status !== 'in_progress' ? 'bg-pen-green' : 'bg-pen-blue'"
                    :style="{ width: `${seat.total ? (seat.answered / seat.total) * 100 : 0}%` }"
            /></span>
        </span>
    </button>
</template>
