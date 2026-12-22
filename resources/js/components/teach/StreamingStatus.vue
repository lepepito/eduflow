<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { Progress } from '@/components/ui/progress';
import { http } from '@/lib/http';
import teach from '@/routes/teach';

type Streaming = { streaming: 'pending' | 'ready' | 'failed' | null; percent: number; qualities: number[] };

/** Où en est la préparation d'une vidéo en plusieurs qualités (B2). */
const props = defineProps<{ media: Streaming & { id: number } }>();
const emit = defineEmits<{ ready: [] }>();
const state = ref<Streaming>(props.media);
let timer = 0;

async function refresh() {
    try {
        state.value = await http<Streaming>('GET', teach.media.show.url(props.media.id));
    } catch {
        // Réseau coupé : on redemandera dans trois secondes.
    }

    if (state.value.streaming !== 'pending') {
        window.clearInterval(timer);
        emit('ready');
    }
}

onMounted(() => {
    if (props.media.streaming === 'pending') {
        timer = window.setInterval(refresh, 3000);
    }
});
onUnmounted(() => window.clearInterval(timer));
</script>

<template>
    <div class="mt-2 text-sm text-ink-soft" role="status">
        <template v-if="state.streaming === 'pending'">
            <p>
                {{
                    $t(
                        'Préparation en plusieurs qualités : :percent %. Vous pouvez quitter la page, la vidéo est déjà lisible.',
                        { percent: state.percent },
                    )
                }}
            </p>
            <Progress :value="state.percent" class="mt-1.5" :label="$t('Préparation')" />
        </template>
        <p v-else-if="state.streaming === 'ready'">
            {{
                $t('Qualités prêtes : :list.', {
                    list: $join(...state.qualities.map((height) => $t(':height p', { height }))),
                })
            }}
        </p>
        <p v-else-if="state.streaming === 'failed'" class="text-pen-red">
            {{ $t("La préparation en plusieurs qualités a échoué. La vidéo d'origine reste lisible.") }}
        </p>
    </div>
</template>
