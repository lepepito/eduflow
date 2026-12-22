<script setup lang="ts">
import { Hand, MicOff } from '@lucide/vue';
import { ref, watchEffect } from 'vue';
import { getInitials } from '@/composables/useInitials';

/** Une personne en classe : son image si la caméra est allumée, sinon ses initiales. */
const props = defineProps<{
    name: string;
    /** Nom dont on tire les initiales, quand l'étiquette dit « Vous ». */
    initials?: string;
    video?: MediaStream | null;
    audio?: (MediaStream | null | undefined)[];
    isMuted: boolean;
    hasHand: boolean;
    isMe?: boolean;
    fit?: 'cover' | 'contain';
}>();
const screen = ref<HTMLVideoElement>();
const sounds = ref<HTMLAudioElement[]>([]);

watchEffect(() => {
    if (screen.value && screen.value.srcObject !== (props.video ?? null)) {
        screen.value.srcObject = props.video ?? null;
    }
});
watchEffect(() => {
    sounds.value.forEach((element, index) => {
        const stream = props.audio?.[index] ?? null;

        if (element.srcObject !== stream) {
            element.srcObject = stream;
        }
    });
});
</script>

<template>
    <figure class="relative flex items-center justify-center overflow-hidden border bg-tint">
        <video
            v-show="video"
            ref="screen"
            autoplay
            playsinline
            muted
            class="size-full bg-black"
            :class="[
                fit === 'contain' ? 'object-contain' : 'object-cover',
                { '-scale-x-100': isMe && fit !== 'contain' },
            ]"
        />
        <span v-if="!video" class="hand text-3xl text-pen-blue" aria-hidden="true">{{
            getInitials(initials ?? name)
        }}</span>
        <!-- Le son est séparé de l'image : on entend une personne dont la caméra est éteinte. -->
        <audio v-for="(_, index) in audio" :key="index" ref="sounds" autoplay />
        <figcaption
            class="absolute inset-x-0 bottom-0 flex items-center gap-1.5 bg-black/65 px-2 py-1 text-xs text-white"
        >
            <MicOff v-if="isMuted" class="size-3.5 shrink-0" :aria-label="$t('Micro coupé')" />
            <span class="truncate">{{ name }}</span>
            <Hand v-if="hasHand" class="ms-auto size-4 shrink-0 text-yellow-300" :aria-label="$t('Main levée')" />
        </figcaption>
    </figure>
</template>
