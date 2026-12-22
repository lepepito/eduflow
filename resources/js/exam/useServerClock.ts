import { computed, onMounted, onUnmounted, ref } from 'vue';

/**
 * L'heure du serveur, vue depuis le navigateur (C3).
 *
 * On mesure le temps écoulé avec performance.now(), un compteur que l'utilisateur ne peut pas régler :
 * avancer ou reculer l'horloge du poste ne change rien à la minuterie.
 */
export function useServerClock(serverNow: string, initialDeadline: string | null) {
    let base = new Date(serverNow).getTime();
    let origin = performance.now();

    const deadline = ref(initialDeadline);
    const current = ref(base);
    const now = () => base + performance.now() - origin;

    /** Recale l'heure à chaque réponse du serveur. `sentAt` retire la moitié du temps de trajet. */
    function sync(iso: string, sentAt?: number) {
        const received = performance.now();
        base = new Date(iso).getTime() + (sentAt === undefined ? 0 : (received - sentAt) / 2);
        origin = received;
        current.value = now();
    }

    const remaining = computed(() =>
        deadline.value === null
            ? null
            : Math.max(0, Math.ceil((new Date(deadline.value).getTime() - current.value) / 1000)),
    );

    let timer = 0;
    onMounted(() => (timer = window.setInterval(() => (current.value = now()), 250)));
    onUnmounted(() => window.clearInterval(timer));

    return { deadline, remaining, now, sync };
}
