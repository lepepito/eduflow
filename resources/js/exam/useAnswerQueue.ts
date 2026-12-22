import { computed, onMounted, onUnmounted, reactive, ref, shallowRef } from 'vue';
import type { LocalAnswer } from '@/exam/answerStore';
import { answerStore } from '@/exam/answerStore';
import { http, HttpError } from '@/lib/http';
import type { AnswerValue } from '@/types';

export type RoomMessage = { id: number; body: string; created_at: string };
export type ServerClock = { status: string; server_now: string; deadline_at: string | null; heartbeat_s?: number };
type SaveResponse = ServerClock & { saved: { question_id: number; seq: number }[]; messages: RoomMessage[] };

const DEBOUNCE = 700;

/**
 * File de réponses (C4). Chaque frappe est écrite sur l'appareil, puis envoyée au serveur, qui confirme
 * ce qu'il a enregistré. Tant qu'une réponse n'est pas confirmée, elle reste dans la file et repart.
 *
 * `seq` augmente à chaque modification : le serveur garde la valeur au plus grand `seq`, donc renvoyer
 * deux fois le même lot, ou l'envoyer dans le désordre, ne change rien.
 */
export function useAnswerQueue(options: {
    attemptId: number;
    /** Adresse signée de la copie : une session expirée n'empêche pas d'enregistrer. */
    url: string;
    answers: { question_id: number; value: AnswerValue; seq: number }[];
    /** Dernière annonce connue, ou rien tant que le WebSocket les apporte. */
    lastMessageId: () => number | undefined;
    now: () => number;
    onResponse: (response: ServerClock & { messages: RoomMessage[] }, sentAt: number) => void;
    onReconnected: (offlineSince: number) => void;
    onClosed: (reason: string | null) => void;
}) {
    const values = reactive(new Map<number, AnswerValue>(options.answers.map((a) => [a.question_id, a.value])));
    const pending = shallowRef(new Map<number, LocalAnswer>());
    const isOnline = ref(true);
    const savedAt = ref<number | null>(null);
    let seq = Math.max(0, ...options.answers.map((a) => a.seq));

    let isStopped = false;
    let sending: Promise<void> | null = null;
    let offlineSince = 0;
    let failures = 0;
    let timer = 0;
    // Le serveur règle le rythme des signes de vie, selon la taille de l'épreuve.
    let heartbeat = 10_000;

    const setPending = (change: (map: Map<number, LocalAnswer>) => void) => {
        const copy = new Map(pending.value);
        change(copy);
        pending.value = copy;
    };

    function setAnswer(questionId: number, value: AnswerValue) {
        const answer: LocalAnswer = {
            question_id: questionId,
            value: value === null ? null : JSON.parse(JSON.stringify(value)),
            seq: ++seq,
            client_at: new Date(options.now()).toISOString(),
        };
        values.set(questionId, value);
        setPending((map) => map.set(questionId, answer));
        void answerStore.put(options.attemptId, answer);
        schedule(isOnline.value ? DEBOUNCE : undefined);
    }

    /** Envoie la file. Une file vide sert de signe de vie. */
    function flush(keepalive = false): Promise<void> {
        return (sending ??= send(keepalive).finally(() => (sending = null)));
    }

    async function send(keepalive: boolean) {
        if (isStopped) {
            return;
        }

        const batch = [...pending.value.values()];
        const wasOffline = !isOnline.value;
        const sentAt = performance.now();

        try {
            const response = await http<SaveResponse>(
                'PUT',
                options.url,
                { answers: batch, offline: wasOffline, last_message_id: options.lastMessageId() },
                { keepalive, timeout: 8000 },
            );

            for (const confirmed of response.saved) {
                // Une réponse modifiée pendant l'envoi a un seq plus grand : elle reste dans la file.
                if (pending.value.get(confirmed.question_id)?.seq === confirmed.seq) {
                    setPending((map) => map.delete(confirmed.question_id));
                    void answerStore.remove(options.attemptId, confirmed.question_id);
                }
            }

            failures = 0;
            heartbeat = 1000 * (response.heartbeat_s ?? 10);
            isOnline.value = true;

            if (batch.length > 0) {
                savedAt.value = options.now();
            }

            options.onResponse(response, sentAt);

            if (wasOffline) {
                options.onReconnected(offlineSince);
            }

            schedule(pending.value.size > 0 ? DEBOUNCE : heartbeat);
        } catch (error) {
            handleFailure(error);
        }
    }

    function goOffline() {
        if (isOnline.value) {
            isOnline.value = false;
            offlineSince = options.now();
        }
    }

    function handleFailure(error: unknown) {
        if (error instanceof HttpError && (error.reason !== null || error.status === 404)) {
            // Le serveur a répondu non : la copie est déjà remise ou l'échéance dépassée.
            stop();
            options.onClosed(error.reason);

            return;
        }

        goOffline();

        // 1 s, 2 s, 4 s puis toutes les 5 s, avec une part de hasard : après une panne, une promotion entière
        // ne revient pas à la même milliseconde.
        failures++;
        schedule(Math.min(5000, 500 * 2 ** failures) * (0.6 + 0.4 * Math.random()));
    }

    function schedule(delay: number | undefined) {
        if (delay === undefined || isStopped) {
            return;
        }

        window.clearTimeout(timer);
        timer = window.setTimeout(() => void flush(), delay);
    }

    function stop() {
        isStopped = true;
        window.clearTimeout(timer);
    }

    const retryNow = () => void flush();
    const leave = () => pending.value.size > 0 && void flush(true);
    const warnBeforeLeaving = (event: BeforeUnloadEvent) => {
        if (!isStopped && pending.value.size > 0) {
            event.preventDefault();
        }
    };

    onMounted(async () => {
        // Réponses restées sur l'appareil lors d'une session précédente : elles priment si elles sont plus récentes.
        const known = new Map(options.answers.map((a) => [a.question_id, a.seq]));

        for (const answer of await answerStore.all(options.attemptId)) {
            if (answer.seq > (known.get(answer.question_id) ?? 0)) {
                seq = Math.max(seq, answer.seq);

                if (!pending.value.has(answer.question_id)) {
                    values.set(answer.question_id, answer.value);
                    setPending((map) => map.set(answer.question_id, answer));
                }
            } else {
                void answerStore.remove(options.attemptId, answer.question_id);
            }
        }

        window.addEventListener('online', retryNow);
        window.addEventListener('offline', goOffline);
        window.addEventListener('pagehide', leave);
        window.addEventListener('beforeunload', warnBeforeLeaving);
        void flush();
    });

    onUnmounted(() => {
        stop();
        window.removeEventListener('online', retryNow);
        window.removeEventListener('offline', goOffline);
        window.removeEventListener('pagehide', leave);
        window.removeEventListener('beforeunload', warnBeforeLeaving);
    });

    return {
        values,
        setAnswer,
        flush,
        stop,
        isOnline,
        savedAt,
        pendingCount: computed(() => pending.value.size),
        clearLocal: () => answerStore.clear(options.attemptId),
    };
}
