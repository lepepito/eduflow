import type { IncidentType } from '@/exam/useSecureMode';
import { http, HttpError } from '@/lib/http';
import exam from '@/routes/exam';

type Incident = { type: IncidentType | 'offline'; client_at: string; details?: Record<string, string | number> };

/** Envoie les incidents au surveillant, dans l'ordre. Pendant une coupure, ils attendent le retour du réseau. */
export function useIncidentReporter(attemptId: number, now: () => number) {
    const queue: Incident[] = [];
    let isSending = false;

    async function drain() {
        if (isSending) {
            return;
        }

        isSending = true;

        while (queue.length > 0) {
            try {
                await http('POST', exam.incident.url(attemptId), queue[0], { timeout: 8000 });
                queue.shift();
            } catch (error) {
                // Refusé par le serveur : inutile d'insister. Réseau coupé : on garde la file.
                if (error instanceof HttpError && error.status < 500 && error.status !== 419 && error.status !== 429) {
                    queue.shift();
                } else {
                    break;
                }
            }
        }

        isSending = false;
    }

    function report(type: Incident['type'], details?: Incident['details']) {
        queue.push({ type, client_at: new Date(now()).toISOString(), details });
        void drain();
    }

    return { report, drain };
}
