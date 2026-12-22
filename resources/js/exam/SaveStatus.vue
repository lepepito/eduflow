<script setup lang="ts">
import { Check, CloudOff, LoaderCircle } from '@lucide/vue';
import { formatClock, formatTime } from '@/lib/format';

/** Dit au candidat, à tout moment, si ses réponses sont à l'abri. */
defineProps<{ isOnline: boolean; pending: number; savedAt: number | null; offlineFor: number }>();
</script>

<template>
    <p
        class="flex items-center gap-2 text-sm"
        role="status"
        :class="isOnline ? 'text-pen-green' : 'font-medium text-pen-red'"
    >
        <template v-if="!isOnline">
            <CloudOff class="size-4 shrink-0" aria-hidden="true" />
            <span>
                {{ $t('Hors ligne depuis :time.', { time: formatClock(offlineFor) }) }}
                {{
                    pending > 0
                        ? $tn(
                              pending,
                              ':count réponse gardée sur cet appareil',
                              ':count réponses gardées sur cet appareil',
                          )
                        : $t('Continuez, rien ne se perd')
                }}
            </span>
        </template>
        <template v-else-if="pending > 0"
            ><LoaderCircle class="size-4 animate-spin" aria-hidden="true" />{{ $t('Enregistrement…') }}</template
        >
        <template v-else
            ><Check class="size-4 stroke-3" aria-hidden="true" />{{
                savedAt
                    ? $t('Enregistré à :time', { time: formatTime(new Date(savedAt).toISOString(), true) })
                    : $t('Tout est enregistré')
            }}</template
        >
    </p>
</template>
