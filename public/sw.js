/*
 * Lecture des cours hors ligne (PWA).
 *
 * Le réseau passe toujours en premier : une page gardée ne s'affiche que s'il est coupé. Seuls les cours et les
 * leçons sont gardés ; jamais un examen, une note, un message ni un document protégé.
 *
 * Une page Inertia existe sous deux formes : le document HTML d'un premier chargement, et ses seules données (JSON)
 * pendant la navigation. On ne garde que les données. Hors ligne, un document est refait en les plaçant dans le
 * dernier document reçu, la « coquille ».
 */
const FILES = 'eduflow-files-v1';
const PAGES = 'eduflow-pages-v1';
const SHELL = '/shell';
const OFFLINE = '/offline.html';
const READABLE = /^\/learn\/courses(\/[^/]+(\/lessons\/[^/]+)?)?$/;
const PAGE_DATA = /(<script data-page="app"[^>]*>)([\s\S]*?)(<\/script>)/;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(FILES)
            .then((files) => files.addAll([OFFLINE, '/favicon.svg']))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((names) => names.filter((name) => ![FILES, PAGES].includes(name)))
            .then((old) => Promise.all(old.map((name) => caches.delete(name))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const { origin, pathname } = new URL(request.url);

    if (
        request.method !== 'GET' ||
        origin !== self.location.origin ||
        request.headers.has('X-Inertia-Partial-Component')
    ) {
        return;
    }

    if (pathname.startsWith('/build/') || pathname === '/favicon.svg') {
        event.respondWith(cacheFirst(FILES, request));
    } else if (pathname.startsWith('/images/')) {
        event.respondWith(cacheFirst(PAGES, request));
    } else if (READABLE.test(pathname) || request.mode === 'navigate' || request.headers.has('X-Keep-Document')) {
        event.respondWith(readPage(request, pathname));
    }
});

/** Pour les fichiers dont le contenu ne change jamais : leur nom porte une empreinte. */
async function cacheFirst(name, request) {
    const cache = await caches.open(name);
    const known = await cache.match(request, { ignoreVary: true });

    if (known) {
        return known;
    }

    const response = await fetch(request);

    if (response.ok) {
        await cache.put(request, response.clone());
    }

    return response;
}

async function readPage(request, pathname) {
    const isVisit = request.headers.has('X-Inertia');

    try {
        const response = await fetch(request);

        if (response.ok && !response.redirected && /json|html/.test(response.headers.get('Content-Type') ?? '')) {
            await keepPage(pathname, response.clone(), isVisit);
        }

        return response;
    } catch (error) {
        const page = await (await caches.open(PAGES)).match(pathname);

        if (isVisit) {
            // Sans copie, l'interface apprend la panne et le dit elle-même.
            return page ?? Promise.reject(error);
        }

        return (page && (await rebuildDocument(page))) ?? caches.match(OFFLINE);
    }
}

async function keepPage(pathname, response, isVisit) {
    const pages = await caches.open(PAGES);
    let data = await response.text();

    if (!isVisit) {
        const found = data.match(PAGE_DATA);

        if (!found) {
            return;
        }

        // La coquille est gardée sans ses données : elle peut venir d'une page de notes.
        await pages.put(SHELL, new Response(data.replace(PAGE_DATA, '$1$3')));
        data = found[2];
    }

    if (READABLE.test(pathname)) {
        const headers = { 'Content-Type': 'application/json', 'X-Inertia': 'true' };
        await pages.put(pathname, new Response(data, { headers }));
    }
}

async function rebuildDocument(page) {
    const shell = await (await caches.open(PAGES)).match(SHELL);

    if (!shell) {
        return null;
    }

    const data = (await page.text()).replaceAll('<', '\\u003c');
    const html = (await shell.text()).replace(PAGE_DATA, (_, open, __, close) => open + data + close);

    return new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}
