<script setup lang="ts">
import { computed, ref } from 'vue';
import { formatNumber } from '@/lib/format';

/**
 * Histogramme d'une seule série. Chaque colonne se lit au survol et au clavier,
 * et le tableau replié donne les mêmes valeurs.
 */
const props = withDefaults(
    defineProps<{
        data: { label: string; value: number; detail?: string }[];
        title: string;
        valueLabel: string;
        format?: (value: number) => string;
        height?: number;
        /** Trait vertical entre deux colonnes, par exemple un seuil de réussite. */
        threshold?: { index: number; label: string };
        /** N'écrit qu'une étiquette sur n sous l'axe. */
        labelEvery?: number;
    }>(),
    { format: (value: number) => formatNumber(value), height: 190, labelEvery: 1, threshold: undefined },
);

const active = ref<number | null>(null);

/** Graduations rondes : 1, 2 ou 5 fois une puissance de dix. */
const ticks = computed(() => {
    const max = Math.max(1, ...props.data.map((item) => item.value));
    const rough = max / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = Math.max(max <= 4 ? 1 : 0, [1, 2, 5, 10].map((n) => n * power).find((n) => n >= rough) ?? rough);
    const count = Math.ceil(max / step);

    return Array.from({ length: count + 1 }, (_, i) => i * step);
});
const top = computed(() => ticks.value[ticks.value.length - 1]);
const share = (value: number) => (value / top.value) * 100;
</script>

<template>
    <figure>
        <figcaption class="mb-3 flex flex-wrap items-baseline justify-between gap-x-4">
            <span class="font-bold">{{ title }}</span>
            <span class="text-sm text-ink-soft">{{ valueLabel }}</span>
        </figcaption>
        <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3" dir="ltr">
            <div class="relative w-10" :style="{ height: `${height}px` }" aria-hidden="true">
                <span
                    v-for="tick in ticks"
                    :key="tick"
                    class="absolute end-0 translate-y-1/2 text-xs leading-none text-ink-soft tabular"
                    :style="{ bottom: `${share(tick)}%` }"
                    >{{ format(tick) }}</span
                >
            </div>
            <div class="relative" :style="{ height: `${height}px` }">
                <span
                    v-for="tick in ticks"
                    :key="tick"
                    class="absolute inset-x-0 border-t"
                    :class="tick === 0 ? 'border-rule-strong' : 'border-rule'"
                    :style="{ bottom: `${share(tick)}%` }"
                    aria-hidden="true"
                />
                <ol class="absolute inset-0 flex">
                    <li
                        v-for="(item, index) in data"
                        :key="index"
                        class="group relative flex flex-1 cursor-default items-end justify-center px-px outline-offset-0"
                        tabindex="0"
                        :aria-label="`${item.label} : ${format(item.value)}`"
                        @mouseenter="active = index"
                        @mouseleave="active = null"
                        @focus="active = index"
                        @blur="active = null"
                    >
                        <span
                            class="block w-full max-w-6 rounded-t-sm bg-pen-blue group-hover:bg-ink group-focus:bg-ink"
                            :style="{ height: `${share(item.value)}%` }"
                        />
                        <span
                            v-if="active === index"
                            class="pointer-events-none absolute z-10 border border-rule-strong bg-paper px-2.5 py-1.5 text-sm whitespace-nowrap shadow-sm"
                            :class="index < data.length / 2 ? 'start-1/2' : 'end-1/2'"
                            :style="{ bottom: `calc(${share(item.value)}% + 6px)` }"
                        >
                            <strong class="block text-base leading-tight tabular">{{ format(item.value) }}</strong>
                            <span class="text-ink-soft">{{ item.detail ?? item.label }}</span>
                        </span>
                    </li>
                </ol>
                <span
                    v-if="threshold"
                    class="pointer-events-none absolute -top-1 bottom-0 border-s-[1.5px] border-dashed border-ink-soft"
                    :style="{ insetInlineStart: `${(threshold.index / data.length) * 100}%` }"
                >
                    <span class="absolute start-1.5 -top-1 bg-paper px-1 text-xs whitespace-nowrap text-ink-soft">{{
                        threshold.label
                    }}</span>
                </span>
            </div>
            <span />
            <ol class="mt-1.5 flex" aria-hidden="true">
                <li
                    v-for="(item, index) in data"
                    :key="index"
                    class="relative h-4 flex-1 text-xs text-ink-soft tabular"
                >
                    <span
                        v-if="index % labelEvery === 0"
                        class="absolute start-1/2 -translate-x-1/2 whitespace-nowrap"
                        >{{ item.label }}</span
                    >
                </li>
            </ol>
        </div>
        <details class="mt-3 text-sm text-ink-soft">
            <summary class="w-fit cursor-pointer">{{ $t('Voir les valeurs') }}</summary>
            <table class="mt-2">
                <tbody>
                    <tr v-for="(item, index) in data" :key="index">
                        <th scope="row" class="pe-6 text-start font-normal">{{ item.detail ?? item.label }}</th>
                        <td class="text-end text-ink tabular">{{ format(item.value) }}</td>
                    </tr>
                </tbody>
            </table>
        </details>
    </figure>
</template>
