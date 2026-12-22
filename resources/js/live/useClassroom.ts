import { computed, onUnmounted, reactive, ref, watch } from 'vue';
import { echo } from '@/lib/echo';
import { http } from '@/lib/http';
import type { ClassState, LiveMessage, Person, Presence, Stroke } from '@/live/types';
import type { Signal } from '@/live/useMesh';
import { useMesh } from '@/live/useMesh';
import live from '@/routes/live';

const PING_EVERY = 20_000;
type DrawEvent = Stroke & { room: number; done: boolean };

/**
 * État partagé d'une classe : qui est là, dans quelle salle, avec la main levée ou non, la discussion et
 * le tableau. Les messages entre navigateurs passent par le canal de présence ; ce qui doit rester
 * (discussion, tableau, présence) est aussi enregistré par le serveur.
 */
export function useClassroom(
    sessionId: number,
    me: Person,
    initial: { state: ClassState; messages: LiveMessage[]; strokes: Stroke[] },
    ice: RTCIceServer[],
) {
    const state = reactive({ ...initial.state });
    const people = ref<Person[]>([me]);
    const presences = reactive(new Map<number, Presence>());
    const mine = reactive<Presence>({
        mic: false,
        camera: null,
        screen: null,
        hand: null,
        room: 0,
        recording: false,
    });
    const messages = ref(initial.messages);
    const strokes = ref(initial.strokes);
    const drafts = reactive(new Map<string, Stroke>());
    const isIn = ref(false);

    const channel = echo().join(`live.${sessionId}`);
    const mesh = useMesh(me.id, ice, (to: number, signal: Signal) => {
        channel.whisper('signal', { from: me.id, to, signal });
    });

    const roomOf = (person: Person) =>
        person.is_host ? (presences.get(person.id)?.room ?? 0) : (state.breakouts[person.id] ?? 0);
    const myRoom = computed(() => (me.is_host ? mine.room : (state.breakouts[me.id] ?? 0)));
    /** Ceux qui sont entrés. Le canal compte aussi ceux qui attendent encore dans l'entrée. */
    const present = computed(() => people.value.filter((person) => person.id === me.id || presences.has(person.id)));
    const others = computed(() => present.value.filter((person) => person.id !== me.id));
    const neighbours = computed(() => others.value.filter((person) => roomOf(person) === myRoom.value));
    const hasBreakouts = computed(() => Object.keys(state.breakouts).length > 0);
    const isRecording = computed(() => mine.recording || [...presences.values()].some((item) => item.recording));

    const tell = () => isIn.value && channel.whisper('state', { from: me.id, ...mine, room: myRoom.value });
    const apply = (next: ClassState) => Object.assign(state, next);

    async function ping(consents?: boolean, keepalive = false) {
        try {
            apply(await http<ClassState>('POST', live.presence.url(sessionId), { consents }, { keepalive }));
        } catch {
            // Réseau coupé : la présence reprendra au prochain signe de vie.
        }
    }

    function draw(event: DrawEvent) {
        if (event.room !== myRoom.value) {
            return;
        }

        const { room: _room, done, ...stroke } = event;
        const draft = drafts.get(stroke.id);
        const whole = draft ? { ...draft, points: [...draft.points, ...stroke.points] } : stroke;

        if (done) {
            drafts.delete(stroke.id);
            strokes.value = [...strokes.value.filter((item) => item.id !== whole.id), whole];
        } else {
            drafts.set(stroke.id, whole);
        }
    }

    const erase = ({ room, ids }: { room: number; ids: string[] | null }) => {
        if (room === myRoom.value) {
            strokes.value = ids === null ? [] : strokes.value.filter((stroke) => !ids.includes(stroke.id));
        }
    };

    channel
        .here((present: Person[]) => (people.value = [me, ...present.filter((person) => person.id !== me.id)]))
        .joining((person: Person) => {
            people.value = [...people.value.filter((item) => item.id !== person.id), person];
            // Laisse au nouvel arrivant le temps d'écouter, puis lui dit où l'on en est.
            window.setTimeout(tell, 400);
        })
        .leaving((person: Person) => {
            people.value = people.value.filter((item) => item.id !== person.id);
            presences.delete(person.id);
            mesh.disconnect(person.id);
        })
        .listen('.session', apply)
        .listen('.message', (message: LiveMessage) => {
            if (message.room === myRoom.value && !messages.value.some((item) => item.id === message.id)) {
                messages.value.push(message);
            }
        })
        .listenForWhisper('state', ({ from, ...presence }: Presence & { from: number }) => {
            const isNew = !presences.has(from);
            presences.set(from, presence);

            if (isNew) {
                tell();
            }
        })
        .listenForWhisper('signal', ({ from, to, signal }: { from: number; to: number; signal: Signal }) => {
            if (to === me.id && isIn.value) {
                mesh.receive(from, signal);
            }
        })
        .listenForWhisper('draw', draw)
        .listenForWhisper('erase', erase);

    // D'abord dire aux autres où je suis, ensuite ouvrir les connexions : ils sauront à qui répondre.
    watch([() => ({ ...mine }), myRoom, isIn], tell);
    // La liste des voisins change quand quelqu'un arrive, part ou change de salle.
    watch(
        () => (isIn.value ? neighbours.value.map((person) => person.id) : []),
        (ids) => mesh.setPeers(ids),
        { deep: true },
    );
    watch(myRoom, async (room) => {
        drafts.clear();
        const content = await http<{ strokes: Stroke[]; messages: LiveMessage[] }>(
            'GET',
            live.room.url(sessionId, { query: { room } }),
        );
        strokes.value = content.strokes;
        messages.value = content.messages;
    });
    let timer = 0;
    async function enter(consents: boolean) {
        isIn.value = true;
        await ping(consents);
        timer = window.setInterval(() => void ping(), PING_EVERY);
    }

    const leave = () => isIn.value && void ping(undefined, true);
    window.addEventListener('pagehide', leave);
    onUnmounted(() => {
        leave();
        window.clearInterval(timer);
        window.removeEventListener('pagehide', leave);
        mesh.close();
        echo().leave(`live.${sessionId}`);
    });

    return {
        state,
        people: present,
        presences,
        mine,
        messages,
        strokes,
        drafts,
        isIn,
        myRoom,
        neighbours,
        hasBreakouts,
        isRecording,
        mesh,
        roomOf,
        enter,
        ping,
        apply,

        /** Trait en cours : les morceaux partent au fil du geste, le trait entier est enregistré à la fin. */
        whisperDraw: (event: DrawEvent) => channel.whisper('draw', event),
        async saveStroke(stroke: Stroke) {
            strokes.value = [...strokes.value, stroke];
            const { id, user_id: _user, ...shape } = stroke;
            await http('POST', live.draw.url(sessionId), { id, room: myRoom.value, shape });
        },
        async eraseStrokes(ids: string[] | null) {
            const event = { room: myRoom.value, ids };
            erase(event);
            channel.whisper('erase', event);
            await http('DELETE', live.erase.url(sessionId), { ids: ids ?? undefined, room: event.room });
        },
        async say(body: string) {
            const message = await http<LiveMessage>('POST', live.message.url(sessionId), { body, room: myRoom.value });

            if (!messages.value.some((item) => item.id === message.id)) {
                messages.value.push(message);
            }
        },
        async configure(
            settings: Partial<Pick<ClassState, 'learners_can_draw'>> & { breakouts?: Record<string, number> | null },
        ) {
            apply(await http<ClassState>('PUT', live.settings.url(sessionId), settings));
        },
        async open() {
            apply(await http<ClassState>('POST', live.open.url(sessionId)));
        },
        async close() {
            apply(await http<ClassState>('POST', live.close.url(sessionId)));
        },
    };
}
