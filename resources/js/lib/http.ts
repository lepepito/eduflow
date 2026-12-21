/** Erreur renvoyée par le serveur, au format Problem Details (RFC 9457) quand il est disponible. */
export class HttpError extends Error {
    constructor(
        public readonly status: number,
        public readonly reason: string | null,
        message: string,
        public readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
    }
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Appel JSON vers les routes de l'examen et de la progression.
 * Une panne réseau lève l'erreur d'origine de fetch (TypeError), jamais une HttpError.
 */
export async function http<T = unknown>(
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    url: string,
    body?: unknown,
    options: { keepalive?: boolean; timeout?: number } = {},
): Promise<T> {
    const isRaw = body instanceof Blob || body instanceof FormData;

    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        keepalive: options.keepalive,
        signal: options.timeout
            ? AbortSignal.timeout(options.timeout)
            : undefined,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body !== undefined && !isRaw
                ? { 'Content-Type': 'application/json' }
                : {}),
        },
        body:
            body === undefined
                ? undefined
                : isRaw
                  ? (body as BodyInit)
                  : JSON.stringify(body),
    });

    const text = await response.text();
    const data = text ? safeParse(text) : null;

    if (!response.ok) {
        throw new HttpError(
            response.status,
            data?.reason ?? null,
            data?.title ?? data?.message ?? response.statusText,
            data?.errors ?? {},
        );
    }

    return data as T;
}

function safeParse(text: string) {
    try {
        return JSON.parse(text);
    } catch {
        return null;
    }
}
