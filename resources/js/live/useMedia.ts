import { computed, reactive, shallowRef } from 'vue';
import type { useMesh } from '@/live/useMesh';

/** Micro, caméra et partage d'écran de la personne. Rien n'est allumé sans un geste de sa part. */
export function useMedia(mesh: ReturnType<typeof useMesh>, onChange: () => void) {
    const mic = shallowRef<MediaStreamTrack | null>(null);
    const camera = shallowRef<MediaStream | null>(null);
    const screen = shallowRef<MediaStream | null>(null);
    const isMicOn = shallowRef(false);
    const errors = reactive({ mic: false, camera: false });
    /** Le micro voyage dans son propre flux, qu'il y ait une caméra ou non. */
    const micStream = shallowRef<MediaStream | null>(null);

    async function toggleMic(force?: boolean) {
        const shouldBeOn = force ?? !isMicOn.value;

        if (shouldBeOn && !mic.value) {
            try {
                micStream.value = await navigator.mediaDevices.getUserMedia({
                    audio: { echoCancellation: true, noiseSuppression: true },
                });
                mic.value = micStream.value.getAudioTracks()[0];
                mesh.publish(mic.value, micStream.value);
                errors.mic = false;
            } catch {
                errors.mic = true;

                return;
            }
        }

        if (mic.value) {
            mic.value.enabled = shouldBeOn;
        }

        isMicOn.value = shouldBeOn && mic.value !== null;
        onChange();
    }

    async function toggleCamera() {
        if (camera.value) {
            stop(camera.value);
            camera.value = null;
        } else {
            try {
                camera.value = await navigator.mediaDevices.getUserMedia({
                    video: { width: { ideal: 640 }, height: { ideal: 360 }, frameRate: { ideal: 24 } },
                });
                camera.value.getTracks().forEach((track) => mesh.publish(track, camera.value!));
                errors.camera = false;
            } catch {
                errors.camera = true;
            }
        }

        onChange();
    }

    async function toggleScreen() {
        if (screen.value) {
            stop(screen.value);
            screen.value = null;
        } else {
            try {
                const stream = await navigator.mediaDevices.getDisplayMedia({ video: { frameRate: 15 }, audio: true });
                screen.value = stream;
                stream.getTracks().forEach((track) => mesh.publish(track, stream));
                // « Arrêter le partage » dans la barre du navigateur.
                stream.getVideoTracks()[0].onended = () => screen.value === stream && void toggleScreen();
            } catch {
                // La personne a fermé la fenêtre de choix.
            }
        }

        onChange();
    }

    function stop(stream: MediaStream) {
        stream.getTracks().forEach((track) => {
            mesh.unpublish(track);
            track.stop();
        });
    }

    return {
        isMicOn: computed(() => isMicOn.value),
        micStream,
        camera,
        screen,
        errors,
        toggleMic,
        toggleCamera,
        toggleScreen,
    };
}
