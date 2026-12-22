import { http } from '@/lib/http';
import teach from '@/routes/teach';

type State = { id: string; chunk_size: number; chunks: number; received: number[] };

/**
 * Envoie un fichier par morceaux et renvoie le média créé, ou null si `shouldStop` a demandé l'arrêt.
 * Le serveur retient les morceaux reçus : rappeler cette fonction avec le même fichier reprend l'envoi.
 */
export async function uploadInChunks(
    file: File,
    options: {
        duration: () => Promise<number | null>;
        onProgress: (sent: number) => void;
        onFinishing?: () => void;
        shouldStop?: () => boolean;
    },
): Promise<{ id: number; title: string } | null> {
    const state = await http<State>('POST', teach.media.start.url(), {
        fingerprint: `${file.name}-${file.size}-${file.lastModified}`,
        name: file.name,
        mime: file.type.split(';')[0],
        size: file.size,
    });
    const received = new Set(state.received);
    const measure = () => options.onProgress(Math.min(file.size, received.size * state.chunk_size));
    measure();

    for (let index = 0; index < state.chunks; index++) {
        if (options.shouldStop?.()) {
            return null;
        }

        if (!received.has(index)) {
            const chunk = file.slice(index * state.chunk_size, (index + 1) * state.chunk_size);
            await http('PUT', teach.media.chunk.url({ upload: state.id, index }), chunk);
            received.add(index);
            measure();
        }
    }

    options.onFinishing?.();

    return http('POST', teach.media.finish.url(state.id), { duration_s: await options.duration() });
}
