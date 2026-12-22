import { ref } from 'vue';

/** Pages gardées par `public/sw.js`. */
const PAGES = 'eduflow-pages-v1';
const READER = 'offline-reader';

export const isOnline = ref(navigator.onLine);
window.addEventListener('online', () => (isOnline.value = true));
window.addEventListener('offline', () => (isOnline.value = false));

/** Le service worker n'existe que sur les pages construites, en HTTPS ou sur localhost. */
export const canKeepOffline = import.meta.env.PROD && 'serviceWorker' in navigator && 'caches' in window;

/** Fait passer la page affichée par le service worker, qui la garde ainsi que sa coquille. */
const keepDocument = () => fetch(location.href, { headers: { 'X-Keep-Document': '1' } });

export async function startOffline(): Promise<void> {
    if (!canKeepOffline) {
        return;
    }

    await navigator.serviceWorker.register('/sw.js');

    if (navigator.serviceWorker.controller) {
        return;
    }

    // À la toute première visite, la page s'est chargée avant le service worker : il la relit, avec ses fichiers.
    await new Promise((resolve) =>
        navigator.serviceWorker.addEventListener('controllerchange', resolve, { once: true }),
    );
    const files = performance
        .getEntriesByType('resource')
        .map(({ name }) => name)
        .filter((name) => name.startsWith(`${location.origin}/build/`));
    await Promise.all([keepDocument(), ...files.map((file) => fetch(file))]);
}

export const forgetPages = async (): Promise<unknown> => canKeepOffline && caches.delete(PAGES);

/** Les cours gardés appartiennent à une personne : un autre compte sur le même appareil repart de zéro. */
export async function rememberReader(userId: number | null): Promise<void> {
    if (!canKeepOffline || userId === null || localStorage.getItem(READER) === String(userId)) {
        return;
    }

    localStorage.setItem(READER, String(userId));
    await forgetPages();
    await keepDocument();
}

/** Vrai si toutes ces pages se lisent déjà sans réseau. */
export async function areKept(paths: string[]): Promise<boolean> {
    const pages = await caches.open(PAGES);
    const found = await Promise.all(paths.map((path) => pages.match(path)));

    return paths.length > 0 && found.every(Boolean);
}

/** Télécharge ces pages et leurs images. Le service worker les garde au passage. */
export async function keepPages(
    paths: string[],
    version: string | null,
    onProgress: (done: number) => void,
): Promise<void> {
    await navigator.serviceWorker.ready;

    for (const [index, path] of paths.entries()) {
        const response = await fetch(path, {
            headers: {
                Accept: 'text/html, application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Inertia': 'true',
                'X-Inertia-Version': version ?? '',
                // Garder une leçon n'est pas la lire : le serveur ne la compte pas comme ouverte.
                Purpose: 'prefetch',
            },
        });

        if (!response.ok) {
            throw new Error(`${response.status} ${path}`);
        }

        const images = JSON.stringify(await response.json()).matchAll(/\/images\/\d+/g);
        await Promise.all([...new Set([...images].map(([image]) => image))].map((image) => fetch(image)));
        onProgress(index + 1);
    }
}
