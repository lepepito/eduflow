import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { ref } from 'vue';

/** Vrai quand le WebSocket est branché. Sinon, les écrans se rabattent sur des appels réguliers. */
export const isLive = ref(false);

let instance: Echo<'reverb'> | null = null;

/** Connexion WebSocket vers Reverb, ouverte seulement par les écrans qui en ont besoin. */
export function echo(): Echo<'reverb'> {
    if (instance) {
        return instance;
    }

    const isSecure = import.meta.env.VITE_REVERB_SCHEME === 'https';
    const port = Number(import.meta.env.VITE_REVERB_PORT ?? 8090);

    instance = new Echo({
        broadcaster: 'reverb',
        Pusher,
        key: import.meta.env.VITE_REVERB_APP_KEY as string,
        // Même hôte que la page : fonctionne aussi depuis un téléphone sur le réseau local.
        wsHost: window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: isSecure,
        enabledTransports: ['ws', 'wss'],
    });

    const connection = instance.connector.pusher.connection;
    isLive.value = connection.state === 'connected';
    connection.bind('state_change', (states: { current: string }) => {
        isLive.value = states.current === 'connected';
    });

    return instance;
}
