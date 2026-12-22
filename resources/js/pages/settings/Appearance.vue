<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import SectionTitle from '@/components/SectionTitle.vue';
import { useAppearance } from '@/composables/useAppearance';
import { TEXT_SCALES, useTextScale } from '@/composables/useTextScale';

const { appearance, updateAppearance } = useAppearance();
const { scale, setScale } = useTextScale();
const themes = [
    { value: 'light', label: 'Cahier', hint: 'Fond blanc, encre bleue' },
    { value: 'dark', label: 'Tableau noir', hint: 'Fond sombre, craies de couleur' },
    { value: 'system', label: 'Comme mon appareil', hint: 'Suit le réglage du système' },
] as const;
</script>

<template>
    <Head :title="$t('Affichage')" />
    <section>
        <SectionTitle :title="$t('Thème')" />
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3" role="radiogroup" :aria-label="$t('Thème')">
            <button
                v-for="theme in themes"
                :key="theme.value"
                type="button"
                role="radio"
                :aria-checked="appearance === theme.value"
                class="border-2 border-rule-strong p-3 text-start aria-checked:border-pen-blue"
                @click="updateAppearance(theme.value)"
            >
                <span class="block font-bold">{{ $t(theme.label) }}</span>
                <span class="block text-sm text-ink-soft">{{ $t(theme.hint) }}</span>
            </button>
        </div>
    </section>
    <section>
        <SectionTitle
            :title="$t('Taille du texte')"
            :description="$t('S\'applique partout, y compris pendant un examen.')"
        />
        <div class="flex flex-wrap gap-2" role="radiogroup" :aria-label="$t('Taille du texte')">
            <button
                v-for="value in TEXT_SCALES"
                :key="value"
                type="button"
                role="radio"
                :aria-checked="scale === value"
                :aria-label="`${Math.round(value * 100)} %`"
                class="flex size-14 items-center justify-center border-2 border-rule-strong font-bold aria-checked:border-pen-blue"
                @click="setScale(value)"
            >
                <span :style="{ fontSize: `${value}rem` }">Aa</span>
            </button>
        </div>
    </section>
</template>
