import { shallowReactive } from 'vue';

/** `key` désigne la connexion de l'expéditeur, `to` celle à laquelle il répond. */
export type Signal = {
    key: string;
    to?: string;
    description?: RTCSessionDescriptionInit;
    candidate?: RTCIceCandidateInit | null;
};

type Connection = {
    pc: RTCPeerConnection;
    key: string;
    /** Connexion de l'autre côté, connue dès sa première description. */
    remoteKey: string | null;
    isMakingOffer: boolean;
};

/** Durée pendant laquelle un signal arrivé trop tôt reste valable. */
const EARLY_MS = 4_000;
/** Une connexion qui n'a pas abouti après ce délai est refaite, un nombre limité de fois. */
const RETRY_MS = 8_000;
const MAX_RETRIES = 3;

const isLinked = (pc: RTCPeerConnection) => ['connected', 'completed'].includes(pc.iceConnectionState);

/**
 * Image et son de navigateur à navigateur : une connexion WebRTC par personne présente dans la même salle,
 * ouverte seulement quand quelqu'un a quelque chose à envoyer.
 *
 * Les deux côtés peuvent proposer en même temps. Dans ce cas, celui dont l'identifiant est le plus petit
 * cède. À la première négociation, il repart d'une connexion neuve : annuler sa propre proposition laisse
 * parfois Chrome sans adresse à envoyer, et la connexion ne s'établit jamais.
 */
export function useMesh(me: number, iceServers: RTCIceServer[], send: (to: number, signal: Signal) => void) {
    /** personne → identifiant de flux → flux */
    const streams = shallowReactive(new Map<number, Map<string, MediaStream>>());
    const connections = new Map<number, Connection>();
    const retries = new Map<number, number>();
    const published = new Map<MediaStreamTrack, MediaStream>();
    /** Signaux d'une personne qui n'est pas encore de ma salle : elle vient peut-être d'y entrer avant moi. */
    const early = new Map<number, { at: number; signals: Signal[] }>();
    /** Les signaux d'une même personne sont traités un par un, dans leur ordre d'arrivée. */
    const queues = new Map<number, Promise<void>>();
    let peers = new Set<number>();

    function forget(id: number, streamId: string) {
        const others = new Map(streams.get(id));
        others.delete(streamId);
        streams.set(id, others);
    }

    function connect(id: number): Connection {
        const existing = connections.get(id);

        if (existing) {
            return existing;
        }

        const pc = new RTCPeerConnection({ iceServers, bundlePolicy: 'max-bundle' });
        const connection: Connection = { pc, key: crypto.randomUUID(), remoteKey: null, isMakingOffer: false };
        connections.set(id, connection);

        pc.onnegotiationneeded = async () => {
            try {
                connection.isMakingOffer = true;
                await pc.setLocalDescription();
                send(id, { key: connection.key, description: pc.localDescription! });
            } catch {
                // La connexion a été fermée entre-temps : rien à envoyer.
            } finally {
                connection.isMakingOffer = false;
            }
        };
        pc.onicecandidate = ({ candidate }) =>
            send(id, { key: connection.key, candidate: candidate?.toJSON() ?? null });
        pc.oniceconnectionstatechange = () => {
            if (isLinked(pc)) {
                retries.delete(id);
            } else if (pc.iceConnectionState === 'failed') {
                pc.restartIce();
            }
        };
        pc.ontrack = ({ streams: [stream] }) => {
            streams.set(id, new Map(streams.get(id)).set(stream.id, stream));
            stream.onremovetrack = () => stream.getTracks().length === 0 && forget(id, stream.id);
        };

        for (const [track, stream] of published) {
            pc.addTrack(track, stream);
        }

        window.setTimeout(() => retry(id, connection), RETRY_MS);

        return connection;
    }

    function retry(id: number, connection: Connection) {
        const count = retries.get(id) ?? 0;

        if (connections.get(id) !== connection || isLinked(connection.pc) || count >= MAX_RETRIES) {
            return;
        }

        retries.set(id, count + 1);
        disconnect(id);

        if (published.size > 0) {
            connect(id);
        }
    }

    function disconnect(id: number) {
        connections.get(id)?.pc.close();
        connections.delete(id);
        streams.delete(id);
    }

    /** Les personnes de ma salle. Les autres sont déconnectées : on ne les entend plus. */
    function setPeers(ids: number[]) {
        const next = new Set(ids);
        [...connections.keys()].filter((id) => !next.has(id)).forEach(disconnect);
        peers = next;

        if (published.size > 0) {
            peers.forEach(connect);
        }

        for (const [id, { at, signals }] of early) {
            if (peers.has(id)) {
                early.delete(id);

                if (Date.now() - at < EARLY_MS) {
                    signals.forEach((signal) => receive(id, signal));
                }
            }
        }
    }

    function publish(track: MediaStreamTrack, stream: MediaStream) {
        const known = [...connections.values()];
        published.set(track, stream);
        known.forEach(({ pc }) => pc.addTrack(track, stream));
        peers.forEach(connect);
    }

    function unpublish(track: MediaStreamTrack) {
        published.delete(track);

        for (const { pc } of connections.values()) {
            const sender = pc.getSenders().find((item) => item.track === track);

            if (sender) {
                pc.removeTrack(sender);
            }
        }
    }

    async function answer(id: number, key: string, description: RTCSessionDescriptionInit) {
        let connection = connect(id);
        const isCollision = connection.isMakingOffer || connection.pc.signalingState !== 'stable';

        if (isCollision && me > id) {
            return;
        }

        const isFirst = connection.remoteKey === null;

        if (isFirst ? isCollision : connection.remoteKey !== key) {
            disconnect(id);
            connection = connect(id);
        }

        connection.remoteKey = key;
        await connection.pc.setRemoteDescription(description);
        await connection.pc.setLocalDescription();
        send(id, { key: connection.key, to: key, description: connection.pc.localDescription! });
    }

    async function handle(id: number, { key, to, description, candidate }: Signal) {
        if (!peers.has(id)) {
            return;
        }

        if (description?.type === 'offer') {
            return answer(id, key, description);
        }

        const connection = connections.get(id);

        if (description && connection?.key === to) {
            connection!.remoteKey = key;
            await connection!.pc.setRemoteDescription(description);
        } else if (candidate && connection?.remoteKey === key) {
            await connection.pc.addIceCandidate(candidate);
        }
    }

    function receive(from: number, signal: Signal) {
        if (!peers.has(from)) {
            const waiting = early.get(from);
            const isRecent = waiting !== undefined && Date.now() - waiting.at < EARLY_MS;
            early.set(from, { at: Date.now(), signals: [...(isRecent ? waiting.signals : []), signal] });

            return;
        }

        const queue = queues.get(from) ?? Promise.resolve();
        // Un signal devenu sans objet (connexion fermée, salle quittée) est sans conséquence.
        queues.set(
            from,
            queue.then(() => handle(from, signal)).catch(() => undefined),
        );
    }

    function close() {
        [...connections.keys()].forEach(disconnect);
        published.forEach((_, track) => track.stop());
        published.clear();
        peers.clear();
    }

    return { streams, setPeers, publish, unpublish, receive, disconnect, close };
}
