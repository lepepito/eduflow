import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { useServerClock } from '@/exam/useServerClock';
import { echo, isLive } from '@/lib/echo';
import { http } from '@/lib/http';
import proctor from '@/routes/proctor';

export type Incident = {
    id: number;
    type: string;
    label: string;
    details: Record<string, string | number> | null;
    created_at: string;
};
export type Seat = {
    id: number;
    seat: number;
    status: 'in_progress' | 'submitted' | 'graded';
    started_at: string;
    deadline_at: string | null;
    submitted_at: string | null;
    submitted_by: string | null;
    last_seen_at: string | null;
    answered: number;
    total: number;
    name: string;
    registration_number: string | null;
    extra_time_percent: number;
    incidents: Incident[];
};
export type RoomState = {
    server_now: string;
    attempts: Seat[];
    messages: { id: number; body: string; created_at: string }[];
};

type Feed =
    | { kind: 'progress'; payload: { attempt_id: number; answered: number; last_seen_at: string } }
    | { kind: 'incident'; payload: { attempt_id: number } & Incident }
    | { kind: 'status'; payload: { attempt_id: number; status: Seat['status']; deadline_at: string | null } };

/** Sans signe de vie depuis ce délai, un candidat est considéré hors ligne (il en envoie un toutes les 10 s). */
const OFFLINE_AFTER = 25;

/**
 * État d'une salle, tenu à jour par WebSocket. Une photographie complète est aussi reprise toutes les
 * 30 secondes, ou toutes les 5 secondes quand le WebSocket est coupé.
 */
export function useRoom(roomId: number, initial: RoomState, onIncident: (seat: Seat, incident: Incident) => void) {
    const seats = ref<Seat[]>(initial.attempts);
    const messages = ref(initial.messages);
    const clock = useServerClock(initial.server_now, null);
    const second = ref(clock.now());
    const flashing = reactive(new Set<number>());

    function apply(state: RoomState) {
        clock.sync(state.server_now);
        seats.value = state.attempts;
        messages.value = state.messages;
    }

    let isLoading = false;
    async function refresh() {
        if (isLoading) {
            return;
        }

        isLoading = true;

        try {
            apply(await http<RoomState>('GET', proctor.rooms.state.url(roomId), undefined, { timeout: 8000 }));
        } catch {
            // Réseau coupé côté surveillant : on garde la dernière photographie et on réessaie.
        } finally {
            isLoading = false;
        }
    }

    const send = async (url: string, body: object) => apply(await http<RoomState>('POST', url, body));

    function flash(id: number) {
        flashing.delete(id);
        requestAnimationFrame(() => flashing.add(id));
        window.setTimeout(() => flashing.delete(id), 1700);
    }

    function receive({ kind, payload }: Feed) {
        const seat = seats.value.find((item) => item.id === payload.attempt_id);

        // Un candidat vient de s'installer : on ne le connaît pas encore.
        if (!seat) {
            void refresh();

            return;
        }

        if (kind === 'progress') {
            seat.answered = payload.answered;
            seat.last_seen_at = payload.last_seen_at;
        } else if (kind === 'status') {
            void refresh();
        } else if (!seat.incidents.some((item) => item.id === payload.id)) {
            seat.incidents.unshift(payload);
            flash(seat.id);
            onIncident(seat, payload);
        }
    }

    const elapsed = (iso: string | null) =>
        iso === null ? Infinity : Math.max(0, (second.value - Date.parse(iso)) / 1000);
    const isOffline = (seat: Seat) => seat.status === 'in_progress' && elapsed(seat.last_seen_at) > OFFLINE_AFTER;
    const remaining = (seat: Seat) =>
        seat.deadline_at === null ? null : Math.max(0, Math.ceil((Date.parse(seat.deadline_at) - second.value) / 1000));

    let ticker = 0;
    let poller = 0;
    onMounted(() => {
        echo()
            .private(`proctor.room.${roomId}`)
            .listen('.feed', receive)
            .listen('.deadline', (event: { attempt_id: number; deadline_at: string }) => {
                const seat = seats.value.find((item) => item.id === event.attempt_id);

                if (seat) {
                    seat.deadline_at = event.deadline_at;
                }
            });
        ticker = window.setInterval(() => (second.value = clock.now()), 1000);

        let ticks = 0;
        poller = window.setInterval(() => {
            ticks++;

            if (!isLive.value || ticks % 6 === 0) {
                void refresh();
            }
        }, 5000);
    });
    onUnmounted(() => {
        echo().leave(`proctor.room.${roomId}`);
        window.clearInterval(ticker);
        window.clearInterval(poller);
    });

    const counts = computed(() => ({
        composing: seats.value.filter((seat) => seat.status === 'in_progress' && !isOffline(seat)).length,
        offline: seats.value.filter(isOffline).length,
        submitted: seats.value.filter((seat) => seat.status !== 'in_progress').length,
        incidents: seats.value.reduce((sum, seat) => sum + seat.incidents.length, 0),
    }));

    return { seats, messages, flashing, counts, isLive, isOffline, elapsed, remaining, send, refresh };
}
