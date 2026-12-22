<script setup lang="ts">
import { Pause, Play, Upload } from '@lucide/vue';
import { computed, onUnmounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { uploadInChunks } from '@/lib/chunkedUpload';
import { formatBytes } from '@/lib/format';
import { HttpError } from '@/lib/http';
import { t } from '@/lib/i18n';

/**
 * Envoi d'une vidéo ou d'un PDF par morceaux de 1 Mo (B2). Après une coupure ou un rechargement,
 * choisir le même fichier reprend l'envoi là où il en était.
 */
const props = defineProps<{ kind: 'video' | 'document' | 'any' }>();
const ACCEPT = {
    video: 'video/mp4,video/webm',
    document: 'application/pdf',
    any: 'video/mp4,video/webm,application/pdf',
};
const emit = defineEmits<{ uploaded: [media: { id: number; title: string }] }>();

const input = ref<HTMLInputElement>();
const file = ref<File | null>(null);
const sent = ref(0);
const status = ref<'idle' | 'sending' | 'paused' | 'waiting' | 'finishing'>('idle');
const error = ref('');
const percent = computed(() => (file.value ? Math.min(100, Math.round((sent.value / file.value.size) * 100)) : 0));
let isGone = false;

/** Durée de la vidéo, lue par le navigateur avant l'envoi. */
const readDuration = (source: File): Promise<number | null> =>
    new Promise((resolve) => {
        const video = document.createElement('video');
        const url = URL.createObjectURL(source);
        const done = (value: number | null) => {
            URL.revokeObjectURL(url);
            resolve(value);
        };
        video.preload = 'metadata';
        video.onloadedmetadata = () => done(Number.isFinite(video.duration) ? Math.round(video.duration) : null);
        video.onerror = () => done(null);
        video.src = url;
    });

async function choose(chosen: File | undefined) {
    if (!chosen) {
        return;
    }

    file.value = chosen;
    error.value = '';
    sent.value = 0;
    await send();
}

async function send() {
    const source = file.value!;
    status.value = 'sending';

    try {
        const media = await uploadInChunks(source, {
            duration: () => (source.type.startsWith('video') ? readDuration(source) : Promise.resolve(null)),
            onProgress: (bytes) => (sent.value = bytes),
            onFinishing: () => (status.value = 'finishing'),
            // Le bouton Pause a pu être pressé pendant l'envoi du morceau précédent.
            shouldStop: () => (status.value as string) === 'paused' || isGone,
        });

        if (media === null) {
            return;
        }

        status.value = 'idle';
        file.value = null;
        emit('uploaded', media);
    } catch (failure) {
        if (failure instanceof HttpError && failure.status < 500 && failure.status !== 419) {
            error.value = failure.status === 422 ? failure.message : t('Envoi refusé.');
            status.value = 'idle';
            file.value = null;

            return;
        }

        // Réseau coupé : on attend, puis on reprend au premier morceau manquant.
        status.value = 'waiting';
        window.setTimeout(() => status.value === 'waiting' && !isGone && void send(), 3000);
    }
}

onUnmounted(() => (isGone = true));
</script>

<template>
    <div
        class="border-2 border-dashed border-rule-strong p-6 text-center"
        @dragover.prevent
        @drop.prevent="choose($event.dataTransfer?.files[0])"
    >
        <template v-if="status === 'idle'">
            <Upload class="mx-auto size-8 text-pen-blue" aria-hidden="true" />
            <p class="mt-2 font-bold">
                {{
                    {
                        video: $t('Déposez une vidéo MP4 ou WebM'),
                        document: $t('Déposez un PDF'),
                        any: $t('Déposez une vidéo MP4 ou WebM, ou un PDF'),
                    }[kind]
                }}
            </p>
            <p class="text-sm text-ink-soft">{{ $t("2 Go au plus. L'envoi reprend tout seul après une coupure.") }}</p>
            <Button type="button" variant="outline" class="mt-3" @click="input?.click()">{{
                $t('Choisir un fichier')
            }}</Button>
        </template>
        <div v-else class="text-start">
            <p class="flex justify-between gap-4">
                <span class="truncate font-medium">{{ file?.name }}</span
                ><span class="shrink-0 tabular">{{ percent }} %</span>
            </p>
            <Progress :value="percent" class="mt-2" :label="$t('Envoi')" />
            <div class="mt-3 flex items-center justify-between gap-4 text-sm">
                <span :class="status === 'waiting' ? 'text-pen-red' : 'text-ink-soft'" role="status">
                    {{
                        status === 'waiting'
                            ? $t("Réseau coupé. L'envoi reprendra tout seul.")
                            : status === 'finishing'
                              ? $t('Vérification du fichier…')
                              : $t(':sent sur :total', { sent: formatBytes(sent), total: formatBytes(file?.size ?? 0) })
                    }}
                </span>
                <Button v-if="status === 'sending'" type="button" size="sm" variant="outline" @click="status = 'paused'"
                    ><Pause />{{ $t('Pause') }}</Button
                >
                <Button v-if="status === 'paused'" type="button" size="sm" variant="outline" @click="send"
                    ><Play />{{ $t('Reprendre') }}</Button
                >
            </div>
        </div>
        <p v-if="error" role="alert" class="mt-2 text-sm text-pen-red">{{ error }}</p>
        <input
            ref="input"
            type="file"
            class="sr-only"
            tabindex="-1"
            :accept="ACCEPT[props.kind]"
            :aria-label="$t('Fichier')"
            @change="choose(($event.target as HTMLInputElement).files?.[0])"
        />
    </div>
</template>
