<script setup lang="ts">
import type Hls from 'hls.js';
import { computed, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { NativeSelect } from '@/components/ui/native-select';

/**
 * Vidéo en diffusion adaptative (B2) : la qualité suit le débit de la connexion, ou le choix de la personne.
 * Tant que les qualités ne sont pas prêtes, le fichier d'origine est lu tel quel.
 */
defineOptions({ inheritAttrs: false });
const props = defineProps<{ url: string; stream: string | null; startAt?: number }>();

const video = useTemplateRef<HTMLVideoElement>('element');
const heights = ref<number[]>([]);
const playing = ref<number | null>(null);
const choice = ref(-1);
const auto = computed(() => (choice.value === -1 ? playing.value : null));
let hls: Hls | null = null;

onMounted(async () => {
    const element = video.value!;

    if (props.stream === null) {
        element.src = props.url;

        return;
    }

    const { default: Player } = await import('hls.js/light');

    if (!Player.isSupported()) {
        // Safari sur iPhone lit le HLS lui-même.
        element.src = element.canPlayType('application/vnd.apple.mpegurl') ? props.stream : props.url;

        return;
    }

    hls = new Player({ startPosition: props.startAt || -1, capLevelToPlayerSize: true, maxBufferLength: 20 });
    hls.on(Player.Events.MANIFEST_PARSED, (_, { levels }) => (heights.value = levels.map((level) => level.height)));
    hls.on(Player.Events.LEVEL_SWITCHED, (_, { level }) => (playing.value = heights.value[level] ?? null));
    hls.on(Player.Events.ERROR, (_, { fatal, type }) => {
        if (!fatal) {
            return;
        }

        if (type === Player.ErrorTypes.MEDIA_ERROR) {
            hls?.recoverMediaError();
        } else {
            // Réseau coupé : le lecteur reprend au retour de la connexion.
            window.addEventListener('online', () => hls?.startLoad(), { once: true });
        }
    });
    hls.loadSource(props.stream);
    hls.attachMedia(element);
});
onUnmounted(() => hls?.destroy());

watch(choice, (level) => {
    if (hls) {
        // La nouvelle qualité prend au prochain segment, sans interrompre l'image.
        hls.nextLevel = level;
    }
});

defineExpose({ video });
</script>

<template>
    <div>
        <video ref="element" controls class="aspect-video w-full bg-black" v-bind="$attrs"><slot /></video>
        <label
            v-if="heights.length > 1"
            class="flex items-center justify-end gap-2 border border-t-0 px-3 py-1.5 text-sm text-ink-soft"
        >
            {{ $t('Qualité') }}
            <NativeSelect v-model="choice" class="h-8 w-auto min-w-36 text-ink">
                <option :value="-1">
                    {{ auto ? $t('Automatique (:height p)', { height: auto }) : $t('Automatique') }}
                </option>
                <option v-for="(height, level) in heights" :key="height" :value="level">
                    {{ $t(':height p', { height }) }}
                </option>
            </NativeSelect>
        </label>
    </div>
</template>
