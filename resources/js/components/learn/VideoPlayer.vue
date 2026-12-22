<script setup lang="ts">
import { useForm, router } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import StreamVideo from '@/components/StreamVideo.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatClock } from '@/lib/format';
import { http } from '@/lib/http';
import type { License } from '@/lib/licenses';
import learn from '@/routes/learn';

export type LessonMedia = {
    id: number;
    kind: string;
    title: string;
    url: string;
    stream: string | null;
    watermark: string[] | null;
    download: string | null;
    credit: string | null;
    license: License;
    duration_s: number | null;
    captions: string | null;
    chapters: { at_seconds: number; title: string }[];
    notes: { id: number; at_seconds: number; body: string }[];
};

/** Lecteur vidéo : reprend à la seconde près, avec chapitres, sous-titres et notes personnelles (A4, B2, B4). */
const props = defineProps<{ media: LessonMedia; startAt: number; activityUrl: string }>();
const emit = defineEmits<{ completed: [] }>();

const player = ref<{ video: HTMLVideoElement | null }>();
const video = computed(() => player.value?.video ?? null);
const position = ref(props.startAt);
const resumedAt = ref<number | null>(null);
const captionsUrl = props.media.captions
    ? URL.createObjectURL(new Blob([props.media.captions], { type: 'text/vtt' }))
    : null;

const currentChapter = computed(() =>
    props.media.chapters.findLast((chapter) => chapter.at_seconds <= position.value + 0.5),
);

/** Vidéo déjà vue jusqu'au bout : elle repart du début. */
const isFinished = props.media.duration_s !== null && props.startAt >= props.media.duration_s - 2;

function resume() {
    if (video.value && props.startAt > 3 && !isFinished) {
        video.value.currentTime = props.startAt;
        resumedAt.value = props.startAt;
    }
}

const seek = (seconds: number) => {
    if (video.value) {
        video.value.currentTime = seconds;
        void video.value.play();
        video.value.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
};

// Temps réellement passé à regarder, envoyé toutes les dix secondes, à la pause et en quittant la page.
let watched = 0;
let lastTick = 0;
let timer = 0;

function tick() {
    const now = performance.now();

    if (video.value && !video.value.paused) {
        watched += (now - lastTick) / 1000;
        position.value = video.value.currentTime;
    }

    lastTick = now;
}

async function send(keepalive = false) {
    tick();

    if (!video.value || (watched < 1 && Math.abs(video.value.currentTime - props.startAt) < 1)) {
        return;
    }

    const seconds = Math.min(60, Math.round(watched));
    watched = 0;

    try {
        const { completed } = await http<{ completed: boolean }>(
            'POST',
            props.activityUrl,
            { seconds, position: video.value.currentTime },
            { keepalive },
        );

        if (completed) {
            emit('completed');
        }
    } catch {
        // Réseau coupé : la prochaine position envoyée remplacera celle-ci.
        watched += seconds;
    }
}

const leave = () => void send(true);

onMounted(() => {
    lastTick = performance.now();
    timer = window.setInterval(() => {
        tick();

        if (watched >= 10) {
            void send();
        }
    }, 500);
    window.addEventListener('pagehide', leave);
});
onUnmounted(() => {
    leave();
    window.clearInterval(timer);
    window.removeEventListener('pagehide', leave);

    if (captionsUrl) {
        URL.revokeObjectURL(captionsUrl);
    }
});

const note = useForm({ at_seconds: 0, body: '' });

function addNote() {
    note.at_seconds = Math.floor(position.value);
    note.submit(learn.notes.store(props.media.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => note.reset(),
    });
}

const removeNote = (id: number) =>
    router.delete(learn.notes.destroy.url(id), { preserveScroll: true, preserveState: true });
</script>

<template>
    <div>
        <StreamVideo
            ref="player"
            :url="media.url"
            :stream="media.stream"
            :start-at="isFinished ? 0 : startAt"
            controlslist="nodownload"
            preload="metadata"
            @loadedmetadata="resume"
            @timeupdate="position = video?.currentTime ?? 0"
            @pause="send()"
            @ended="send()"
        >
            <track v-if="captionsUrl" kind="captions" :src="captionsUrl" srclang="fr" label="Français" default />
        </StreamVideo>
        <p
            v-if="resumedAt !== null"
            class="flex flex-wrap items-center justify-between gap-2 bg-tint px-4 py-2 text-sm"
        >
            {{ $t('Reprise à :time, là où vous vous étiez arrêté.', { time: formatClock(resumedAt) }) }}
            <button type="button" class="text-pen-blue underline underline-offset-4" @click="seek(0)">
                {{ $t('Revoir depuis le début') }}
            </button>
        </p>

        <div class="mt-6 grid grid-cols-1 gap-x-10 gap-y-8 sm:grid-cols-2">
            <section v-if="media.chapters.length">
                <h2 class="font-bold">{{ $t('Chapitres') }}</h2>
                <ol class="mt-2">
                    <li v-for="chapter in media.chapters" :key="chapter.at_seconds">
                        <button
                            type="button"
                            class="flex w-full items-baseline gap-3 py-1 text-start hover:text-pen-blue"
                            :aria-current="currentChapter === chapter ? 'true' : undefined"
                            @click="seek(chapter.at_seconds)"
                        >
                            <span class="w-12 shrink-0 font-mono text-sm text-ink-soft tabular" dir="ltr">{{
                                formatClock(chapter.at_seconds)
                            }}</span>
                            <span class="-mx-1 px-1" :class="{ 'marker font-bold': currentChapter === chapter }">{{
                                chapter.title
                            }}</span>
                        </button>
                    </li>
                </ol>
            </section>
            <section>
                <h2 class="font-bold">{{ $t('Mes notes') }}</h2>
                <ul v-if="media.notes.length" class="mt-2">
                    <li v-for="item in media.notes" :key="item.id" class="group flex items-baseline gap-3 py-1">
                        <button
                            type="button"
                            class="w-12 shrink-0 text-start font-mono text-sm text-pen-blue tabular underline underline-offset-4"
                            dir="ltr"
                            @click="seek(item.at_seconds)"
                        >
                            {{ formatClock(item.at_seconds) }}
                        </button>
                        <span dir="auto" class="min-w-0 flex-1">{{ item.body }}</span>
                        <button
                            type="button"
                            class="self-center text-ink-soft hover:text-pen-red"
                            :aria-label="$t('Supprimer la note')"
                            @click="removeNote(item.id)"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </li>
                </ul>
                <form class="mt-3 flex gap-2" @submit.prevent="addNote">
                    <Input
                        v-model="note.body"
                        maxlength="1000"
                        required
                        :aria-label="$t('Nouvelle note')"
                        :placeholder="$t('Note à :time', { time: formatClock(position) })"
                    />
                    <Button type="submit" variant="outline" :disabled="note.processing">{{ $t('Ajouter') }}</Button>
                </form>
                <InputError :message="note.errors.body" />
            </section>
        </div>
    </div>
</template>
