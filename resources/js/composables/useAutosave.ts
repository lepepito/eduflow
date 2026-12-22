import { onMounted, onUnmounted, ref } from 'vue';

export type SaveState = 'idle' | 'pending' | 'saving' | 'saved' | 'error';

/**
 * Enregistre pendant la frappe. Les changements s'accumulent, partent après une pause, et sont
 * renvoyés tant que le serveur ne les a pas confirmés.
 */
export function useAutosave<T extends object>(
    save: (changes: Partial<T>, keepalive: boolean) => Promise<unknown>,
    delay = 900,
) {
    const state = ref<SaveState>('idle');
    const savedAt = ref<string | null>(null);
    let changes: Partial<T> = {};
    let timer = 0;

    async function flush(keepalive = false) {
        window.clearTimeout(timer);

        if (Object.keys(changes).length === 0) {
            return;
        }

        const batch = changes;
        changes = {};
        state.value = 'saving';

        try {
            await save(batch, keepalive);
            savedAt.value = new Date().toISOString();
            state.value = Object.keys(changes).length > 0 ? 'pending' : 'saved';
        } catch {
            changes = { ...batch, ...changes };
            state.value = 'error';
            timer = window.setTimeout(() => void flush(), 5000);
        }
    }

    function change(update: Partial<T>, wait = delay) {
        changes = { ...changes, ...update };
        state.value = 'pending';
        window.clearTimeout(timer);
        timer = window.setTimeout(() => void flush(), wait);
    }

    const leave = () => void flush(true);
    onMounted(() => window.addEventListener('pagehide', leave));
    onUnmounted(() => {
        leave();
        window.removeEventListener('pagehide', leave);
    });

    return { state, savedAt, change, flush };
}
