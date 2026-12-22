import type { Ref } from 'vue';
import { ref, watch } from 'vue';
import { uploadInChunks } from '@/lib/chunkedUpload';
import { http } from '@/lib/http';
import live from '@/routes/live';

/**
 * Enregistrement de la classe (D2) : l'onglet du formateur, avec le son de tous et son propre micro.
 * À l'arrêt, le fichier part par morceaux et la rediffusion apparaît dans le cours.
 */
export function useRecorder(sessionId: number, microphone: Ref<MediaStream | null>) {
    const status = ref<'idle' | 'recording' | 'sending' | 'sent' | 'failed'>('idle');
    const percent = ref(0);
    let recorder: MediaRecorder | null = null;
    let startedAt = 0;

    async function start() {
        let tab: MediaStream;

        try {
            // `preferCurrentTab` propose directement cet onglet ; les navigateurs qui l'ignorent demandent lequel.
            tab = await navigator.mediaDevices.getDisplayMedia({
                video: { frameRate: 15 },
                audio: true,
                preferCurrentTab: true,
            } as DisplayMediaStreamOptions);
        } catch {
            return;
        }

        const mixer = new AudioContext();
        const output = mixer.createMediaStreamDestination();
        const mix = (stream: MediaStream | null) =>
            stream?.getAudioTracks().length && mixer.createMediaStreamSource(stream).connect(output);
        mix(tab);
        // Le micro peut être allumé en cours d'enregistrement.
        const unwatch = watch(microphone, mix, { immediate: true });

        const parts: Blob[] = [];
        recorder = new MediaRecorder(new MediaStream([...tab.getVideoTracks(), ...output.stream.getAudioTracks()]), {
            mimeType: 'video/webm',
            videoBitsPerSecond: 900_000,
        });
        recorder.ondataavailable = (event) => parts.push(event.data);
        recorder.onstop = () => {
            unwatch();
            tab.getTracks().forEach((track) => track.stop());
            void mixer.close();
            void send(new File(parts, `classe-${sessionId}.webm`, { type: 'video/webm', lastModified: startedAt }));
        };
        tab.getVideoTracks()[0].onended = stop;
        startedAt = Date.now();
        recorder.start(1000);
        status.value = 'recording';
    }

    async function send(file: File) {
        status.value = 'sending';

        try {
            const seconds = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
            const media = await uploadInChunks(file, {
                duration: () => Promise.resolve(seconds),
                onProgress: (sent) => (percent.value = Math.round((sent / file.size) * 100)),
            });
            await http('POST', live.recording.url(sessionId), { media_id: media!.id });
            status.value = 'sent';
        } catch {
            status.value = 'failed';
        }
    }

    const stop = () => recorder?.state === 'recording' && recorder.stop();

    return { status, percent, start, stop };
}
