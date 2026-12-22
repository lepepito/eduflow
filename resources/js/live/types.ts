export type LiveState = 'scheduled' | 'live' | 'ended' | 'missed';

export type LiveSummary = {
    id: number;
    title: string;
    starts_at: string;
    duration_min: number;
    is_recorded: boolean;
    opened_at: string | null;
    closed_at: string | null;
    state: LiveState;
    course: { title: string; slug: string; cover: string };
    group: string | null;
    host: string;
    has_recording: boolean;
};

/** Ce que le serveur dit de la classe, par WebSocket ou à chaque signe de vie. */
export type ClassState = { state: LiveState; breakouts: Record<string, number>; learners_can_draw: boolean };

export type Person = { id: number; name: string; is_host: boolean };

/** Ce que chacun dit de lui-même aux autres. Les flux sont désignés par leur identifiant WebRTC. */
export type Presence = {
    mic: boolean;
    camera: string | null;
    screen: string | null;
    hand: number | null;
    room: number;
    /** Le formateur enregistre : tout le monde doit le voir. */
    recording: boolean;
};

export type LiveMessage = {
    id: number;
    room: number;
    body: string;
    created_at: string;
    user_id: number;
    author: string;
};

export const CHALKS = {
    white: '#eef3ec',
    yellow: '#f3cf74',
    blue: '#a9b8ff',
    red: '#ff9aa8',
    green: '#7fd6a2',
} as const;
export type Chalk = keyof typeof CHALKS;

/** Un trait (points à la suite : x, y, x, y…) ou un texte posé en x, y. Le tableau mesure 1600 par 900. */
export type Stroke = {
    id: string;
    user_id: number;
    type: 'path' | 'text';
    color: Chalk;
    size: number;
    points: number[];
    text?: string | null;
};
