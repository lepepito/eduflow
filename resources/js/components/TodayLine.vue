<script setup lang="ts">
import { formatDate } from '@/lib/format';

/** La date du jour, écrite à la main et soulignée en rouge, comme en haut de chaque page de cahier. */
const today = formatDate(new Date().toISOString(), 'full');
</script>

<template>
    <p class="relative inline-block hand text-xl text-pen-blue first-letter:uppercase">
        {{ today }}
        <svg
            class="absolute inset-x-0 -bottom-0.5 h-1.5 w-full"
            viewBox="0 0 200 6"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <path
                d="M1 3.4C40 2.1 90 4.2 130 2.8s50 .9 69 .2"
                fill="none"
                stroke="var(--margin)"
                stroke-width="1.8"
                vector-effect="non-scaling-stroke"
                stroke-linecap="round"
            />
        </svg>
    </p>
</template>
