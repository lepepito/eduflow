<script setup lang="ts">
import { CloudOff, Wifi, WifiOff } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { formatClock, formatTime } from '@/lib/format';
import { t, tn } from '@/lib/i18n';

/**
 * Une copie d'examen miniature : le visiteur répond, coupe le réseau, répond encore, puis le rétablit.
 * Le principe est celui de la vraie page d'examen, en plus simple et sans serveur.
 */
const DURATION = 12 * 60;
const choices = [
    { id: 'a', text: 'Elle est toujours générée automatiquement' },
    { id: 'b', text: "Elle référence la clé primaire d'une autre table" },
    { id: 'c', text: 'Elle interdit les doublons dans sa table' },
];

const remaining = ref(DURATION);
const isOnline = ref(true);
const choice = ref<string | null>(null);
const text = ref('');
const pending = ref(new Set<string>());
const savedAt = ref<string | null>(null);
const cutFor = ref(0);
let timer = 0;

onMounted(() => {
    timer = window.setInterval(() => {
        remaining.value = remaining.value > 0 ? remaining.value - 1 : DURATION;
        cutFor.value = isOnline.value ? 0 : cutFor.value + 1;
    }, 1000);
});
onUnmounted(() => window.clearInterval(timer));

function changed(question: string) {
    pending.value = new Set(pending.value).add(question);

    if (isOnline.value) {
        window.setTimeout(flush, 350);
    }
}

function flush() {
    if (isOnline.value && pending.value.size > 0) {
        pending.value = new Set();
        savedAt.value = new Date().toISOString();
    }
}

function toggleNetwork() {
    isOnline.value = !isOnline.value;
    window.setTimeout(flush, 500);
}

const status = computed(() => {
    if (!isOnline.value) {
        return pending.value.size === 0
            ? t('Hors ligne depuis :time. Continuez, rien ne se perd.', { time: formatClock(cutFor.value) })
            : tn(
                  pending.value.size,
                  'Hors ligne : :count réponse gardée sur cet appareil.',
                  'Hors ligne : :count réponses gardées sur cet appareil.',
              );
    }

    if (pending.value.size > 0) {
        return t('Envoi…');
    }

    return savedAt.value
        ? t('Réponses enregistrées à :time', { time: formatTime(savedAt.value, true) })
        : t('Chaque réponse est enregistrée aussitôt.');
});
</script>

<template>
    <div class="w-full border border-rule-strong bg-paper">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 border-b border-rule-strong px-5 py-3">
            <p class="font-bold">{{ $t('Examen : bases de données') }}</p>
            <p class="font-mono text-lg font-semibold tabular" dir="ltr">{{ formatClock(remaining) }}</p>
        </div>

        <div class="grid grid-cols-[3.25rem_minmax(0,1fr)] sm:grid-cols-[4.5rem_minmax(0,1fr)]">
            <div class="border-e-2 border-margin py-5 text-center">
                <span class="hand text-lg text-pen-blue">1</span>
                <span class="block text-xs text-ink-soft">{{ $t('2 pts') }}</span>
            </div>
            <fieldset class="px-4 py-5 sm:px-6">
                <legend class="float-start mb-3 w-full font-medium">{{ $t('Que fait une clé étrangère ?') }}</legend>
                <label
                    v-for="option in choices"
                    :key="option.id"
                    class="clear-both -mx-2 flex cursor-pointer items-start gap-3 rounded-sm px-2 py-1.5"
                    :class="choice === option.id ? 'marker' : 'hover:bg-tint'"
                >
                    <input
                        v-model="choice"
                        type="radio"
                        name="demo"
                        :value="option.id"
                        class="mt-1.5 accent-pen-blue"
                        @change="changed('1')"
                    />
                    {{ $t(option.text) }}
                </label>
            </fieldset>

            <div class="border-e-2 border-margin pb-5 text-center">
                <span class="hand text-lg text-pen-blue">2</span>
                <span class="block text-xs text-ink-soft">{{ $t('3 pts') }}</span>
            </div>
            <div class="px-4 pb-5 sm:px-6">
                <label for="demo-text" class="mb-2 block font-medium">{{
                    $t('Donnez un exemple de clé étrangère.')
                }}</label>
                <textarea
                    id="demo-text"
                    v-model="text"
                    rows="2"
                    class="w-full resize-none seyes-faint bg-local px-1 leading-8 outline-none [--cell:2rem]"
                    :placeholder="$t('Écrivez ici')"
                    @input="changed('2')"
                />
            </div>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-3 border-t border-rule-strong px-5 py-3"
            :class="isOnline ? 'bg-tint' : 'bg-pen-red-soft'"
        >
            <p
                class="flex min-w-0 flex-1 basis-52 items-center gap-2 text-sm"
                :class="isOnline ? 'text-pen-green' : 'text-pen-red'"
                role="status"
            >
                <CloudOff v-if="!isOnline" class="size-4 shrink-0" aria-hidden="true" />
                {{ status }}
            </p>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-md border border-rule-strong bg-paper px-3 py-1.5 text-sm font-medium hover:border-ink"
                @click="toggleNetwork"
            >
                <component :is="isOnline ? WifiOff : Wifi" class="size-4" aria-hidden="true" />
                {{ isOnline ? $t('Couper le réseau') : $t('Rétablir le réseau') }}
            </button>
        </div>
    </div>
</template>
