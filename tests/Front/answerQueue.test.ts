import { afterEach, beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import type { LocalAnswer } from '@/exam/answerStore';
import { useAnswerQueue } from '@/exam/useAnswerQueue';
import { HttpError } from '@/lib/http';
import { mounted } from './helpers';

type Batch = { answers: LocalAnswer[]; offline: boolean };
const { http, stored } = vi.hoisted(() => ({
    http: vi.fn<(method: string, url: string, body?: unknown) => Promise<unknown>>(),
    stored: new Map<number, LocalAnswer>(),
}));

vi.mock('@/lib/http', async (original) => ({ ...(await original<object>()), http }));
vi.mock('@/exam/answerStore', () => ({
    answerStore: {
        all: () => Promise.resolve([...stored.values()]),
        put: (_: number, answer: LocalAnswer) => Promise.resolve(void stored.set(answer.question_id, answer)),
        remove: (_: number, id: number) => Promise.resolve(void stored.delete(id)),
        clear: () => Promise.resolve(stored.clear()),
    },
}));

/** Le serveur : garde chaque réponse au plus grand `seq` et confirme ce qu'il a reçu. */
const server = new Map<number, LocalAnswer>();
const accept = (body: unknown) => {
    const { answers } = body as Batch;
    answers.forEach(
        (answer) => (server.get(answer.question_id)?.seq ?? 0) < answer.seq && server.set(answer.question_id, answer),
    );

    return {
        status: 'in_progress',
        server_now: '',
        deadline_at: null,
        messages: [],
        saved: answers.map(({ question_id, seq }) => ({ question_id, seq })),
    };
};
const batches = () => http.mock.calls.filter(([method]) => method === 'PUT').map(([, , body]) => body as Batch);
const online = () => http.mockImplementation((_, __, body) => Promise.resolve(accept(body)));
const offline = () => http.mockRejectedValue(new TypeError('Failed to fetch'));
const text = (value: string) => ({ text: value });

const handlers = { onResponse: vi.fn(), onReconnected: vi.fn(), onClosed: vi.fn() };
const start = (answers: { question_id: number; value: { text: string }; seq: number }[] = []) =>
    mounted(() =>
        useAnswerQueue({
            attemptId: 1,
            url: '/save',
            answers,
            lastMessageId: () => 0,
            now: () => Date.now(),
            ...handlers,
        }),
    );

describe('file de réponses de l’examen (C4)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.clearAllMocks();
        stored.clear();
        server.clear();
        online();
    });
    afterEach(() => vi.useRealTimers());

    it('envoie une réponse moins d’une seconde après la dernière frappe', async () => {
        const { result: queue, app } = start();
        queue.setAnswer(7, text('S'));
        queue.setAnswer(7, text('SELECT'));
        await vi.advanceTimersByTimeAsync(800);

        expect(server.get(7)?.value).toEqual(text('SELECT'));
        expect(queue.pendingCount.value).toBe(0);
        expect(stored.size).toBe(0);
        app.unmount();
    });

    it('garde tout pendant une coupure de 90 secondes, puis envoie en une fois', async () => {
        const { result: queue, app } = start();
        await vi.advanceTimersByTimeAsync(100);
        offline();

        for (let question = 1; question <= 5; question++) {
            queue.setAnswer(question, text(`Réponse ${question}`));
        }

        await vi.advanceTimersByTimeAsync(90_000);
        expect(server.size).toBe(0);
        expect(stored.size).toBe(5);
        expect(queue.isOnline.value).toBe(false);

        online();
        const before = batches().length;
        await vi.advanceTimersByTimeAsync(5000);

        expect(server.size).toBe(5);
        expect(batches()[before]).toMatchObject({ offline: true });
        expect(batches()[before].answers).toHaveLength(5);
        expect(queue.pendingCount.value).toBe(0);
        expect(handlers.onReconnected).toHaveBeenCalledOnce();
        app.unmount();
    });

    it('ne perd pas une réponse modifiée pendant son envoi', async () => {
        const { result: queue, app } = start();
        await vi.advanceTimersByTimeAsync(100);
        let arrive!: () => void;
        http.mockImplementationOnce((_, __, body) => new Promise((resolve) => (arrive = () => resolve(accept(body)))));
        queue.setAnswer(3, text('première'));
        await vi.advanceTimersByTimeAsync(800);

        queue.setAnswer(3, text('seconde'));
        arrive();
        await vi.advanceTimersByTimeAsync(0);
        expect(queue.pendingCount.value).toBe(1);

        await vi.advanceTimersByTimeAsync(800);
        expect(server.get(3)?.value).toEqual(text('seconde'));
        app.unmount();
    });

    it('retrouve ce qui est resté sur l’appareil après la fermeture de l’onglet', async () => {
        const answer = (question_id: number, value: string, seq: number): LocalAnswer => ({
            question_id,
            value: text(value),
            seq,
            client_at: '',
        });
        stored.set(1, answer(1, 'jamais arrivée', 4));
        stored.set(2, answer(2, 'plus vieille que le serveur', 1));

        const { result: queue, app } = start([{ question_id: 2, value: text('sur le serveur'), seq: 3 }]);
        await vi.advanceTimersByTimeAsync(100);

        expect(queue.values.get(1)).toEqual(text('jamais arrivée'));
        expect(queue.values.get(2)).toEqual(text('sur le serveur'));
        expect(server.get(1)?.value).toEqual(text('jamais arrivée'));
        app.unmount();
    });

    it('donne signe de vie toutes les dix secondes, même sans rien à envoyer', async () => {
        const { app } = start();
        await vi.advanceTimersByTimeAsync(30_500);

        expect(batches().length).toBe(4);
        app.unmount();
    });

    it('suit le rythme demandé par le serveur', async () => {
        http.mockImplementation((_, __, body) => Promise.resolve({ ...accept(body), heartbeat_s: 30 }));
        const { app } = start();
        await vi.advanceTimersByTimeAsync(61_000);

        expect(batches().length).toBe(3);
        app.unmount();
    });

    it('s’arrête quand le serveur a fermé la copie', async () => {
        const { result: queue, app } = start();
        await vi.advanceTimersByTimeAsync(100);
        http.mockRejectedValue(new HttpError(409, 'deadline_passed', 'Le temps est écoulé.'));
        queue.setAnswer(1, text('trop tard'));
        await vi.advanceTimersByTimeAsync(60_000);

        expect(handlers.onClosed).toHaveBeenCalledExactlyOnceWith('deadline_passed');
        expect(batches()).toHaveLength(2);
        app.unmount();
    });
});
