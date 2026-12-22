import type { AnswerValue } from '@/types';

export type LocalAnswer = { question_id: number; value: AnswerValue; seq: number; client_at: string };
type StoredAnswer = LocalAnswer & { attempt_id: number };

/**
 * Réponses non encore confirmées par le serveur, gardées dans IndexedDB : elles survivent
 * à une coupure, à la fermeture de l'onglet et au redémarrage du poste (C4).
 */
const open = (): Promise<IDBDatabase> =>
    new Promise((resolve, reject) => {
        const request = indexedDB.open('eduflow-exam', 1);
        request.onupgradeneeded = () =>
            request.result.createObjectStore('answers', { keyPath: ['attempt_id', 'question_id'] });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });

let database: Promise<IDBDatabase> | null = null;

async function run<T>(mode: IDBTransactionMode, action: (store: IDBObjectStore) => IDBRequest<T>): Promise<T> {
    const db = await (database ??= open());

    return new Promise((resolve, reject) => {
        const request = action(db.transaction('answers', mode).objectStore('answers'));
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

const byAttempt = (attemptId: number) => IDBKeyRange.bound([attemptId, 0], [attemptId, Number.MAX_SAFE_INTEGER]);

// Navigation privée ou stockage refusé : la file reste alors en mémoire, l'examen continue.
export const answerStore = {
    all: (attemptId: number): Promise<LocalAnswer[]> =>
        run<StoredAnswer[]>('readonly', (store) => store.getAll(byAttempt(attemptId))).catch(() => []),
    put: (attemptId: number, answer: LocalAnswer): Promise<void> =>
        run('readwrite', (store) => store.put({ ...answer, attempt_id: attemptId })).then(noop, noop),
    remove: (attemptId: number, questionId: number): Promise<void> =>
        run('readwrite', (store) => store.delete([attemptId, questionId])).then(noop, noop),
    clear: (attemptId: number): Promise<void> =>
        run('readwrite', (store) => store.delete(byAttempt(attemptId))).then(noop, noop),
};

function noop() {}
