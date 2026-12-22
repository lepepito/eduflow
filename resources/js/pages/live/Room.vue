<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Circle,
    Hand,
    LogOut,
    Mic,
    MicOff,
    MonitorUp,
    PencilOff,
    PhoneOff,
    Send,
    Users,
    Video,
    VideoOff,
} from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AppLogo from '@/components/AppLogo.vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import StatusTag from '@/components/StatusTag.vue';
import StreamVideo from '@/components/StreamVideo.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Toaster } from '@/components/ui/sonner';
import { isLive } from '@/lib/echo';
import { formatClock, formatDateTime, formatDuration, formatTime } from '@/lib/format';
import { HttpError } from '@/lib/http';
import { t } from '@/lib/i18n';
import Board from '@/live/Board.vue';
import BreakoutDialog from '@/live/BreakoutDialog.vue';
import type { ClassState, LiveMessage, LiveSummary, Person, Stroke } from '@/live/types';
import { useClassroom } from '@/live/useClassroom';
import { useMedia } from '@/live/useMedia';
import { useRecorder } from '@/live/useRecorder';
import VideoTile from '@/live/VideoTile.vue';

/** Classe en direct : le tableau au centre, les personnes autour, la discussion sur le côté (D1). */
const props = defineProps<{
    session: LiveSummary;
    state: ClassState;
    me: Person;
    back: string;
    consented: boolean;
    messages: LiveMessage[];
    strokes: Stroke[];
    recording: { url: string; stream: string | null } | null;
    ice: RTCIceServer[];
}>();

const room = useClassroom(
    props.session.id,
    props.me,
    { state: props.state, messages: props.messages, strokes: props.strokes },
    props.ice,
);
const { state, people, presences, mine, isIn, myRoom, neighbours, hasBreakouts } = room;
const media = useMedia(room.mesh, () => {
    mine.mic = media.isMicOn.value;
    mine.camera = media.camera.value?.id ?? null;
    mine.screen = media.screen.value?.id ?? null;
});
const recorder = useRecorder(props.session.id, media.micStream);
watch(recorder.status, (status) => (mine.recording = status === 'recording'));
const host = computed(() => people.value.find((person) => person.is_host));
const isHost = props.me.is_host;

// ——— Entrer, ouvrir, terminer ———
const consents = ref(props.consented);
const canSpeak = computed(() => isHost || !props.session.is_recorded || consents.value);
const now = ref(Date.now());
const ticker = window.setInterval(() => (now.value = Date.now()), 1000);
// Avant l'ouverture, la page redemande l'état de temps en temps, au cas où le WebSocket serait coupé.
const poller = window.setInterval(() => !isIn.value && state.state === 'scheduled' && void room.ping(), 15_000);
onUnmounted(() => [ticker, poller].forEach(window.clearInterval));
const elapsed = computed(() => (now.value - Date.parse(props.session.opened_at ?? openedAt.value)) / 1000);
const openedAt = ref(new Date().toISOString());

async function guarded(action: () => Promise<unknown>) {
    try {
        await action();
    } catch (error) {
        toast.error(error instanceof HttpError ? error.message : t('Réseau coupé. Réessayez.'));
    }
}

const open = () =>
    guarded(async () => {
        openedAt.value = new Date().toISOString();
        await room.open();
        await room.enter(true);
    });
const finish = () =>
    guarded(async () => {
        recorder.stop();
        await room.close();
    });
const leave = () => router.visit(props.back);

// ——— Scène : le tableau, ou un écran partagé ———
const stage = ref<'board' | number>('board');
const sharing = computed(() => [
    ...(media.screen.value ? [{ id: props.me.id, name: t('Votre écran'), stream: media.screen.value }] : []),
    ...neighbours.value.flatMap((person) => {
        const stream = room.mesh.streams.get(person.id)?.get(presences.get(person.id)?.screen ?? '');

        return stream ? [{ id: person.id, name: t('Écran de :name', { name: person.name }), stream }] : [];
    }),
]);
const shown = computed(() => sharing.value.find((item) => item.id === stage.value));
// Un écran qui commence à être partagé passe au premier plan ; quand il s'arrête, le tableau revient.
watch(
    () => sharing.value.map((item) => item.id),
    (ids, before) => {
        const started = ids.find((id) => !before?.includes(id) && id !== props.me.id);

        if (started !== undefined) {
            stage.value = started;
        } else if (stage.value !== 'board' && !ids.includes(stage.value)) {
            stage.value = 'board';
        }
    },
);

const canDraw = computed(() => isHost || state.learners_can_draw || myRoom.value > 0);
const onStroke = (stroke: Stroke, done: boolean) => room.whisperDraw({ ...stroke, room: myRoom.value, done });

// ——— Vignettes : ceux qui montrent quelque chose ou parlent, plus soi-même ———
const tiles = computed(() =>
    neighbours.value
        .map((person) => {
            const presence = presences.get(person.id);
            const streams = room.mesh.streams.get(person.id);

            return {
                person,
                video: streams?.get(presence?.camera ?? '') ?? null,
                audio: [...(streams?.values() ?? [])].filter((stream) => stream.getAudioTracks().length > 0),
                isMuted: !presence?.mic,
                hand: presence?.hand ?? null,
            };
        })
        .sort((a, b) => Number(b.person.is_host) - Number(a.person.is_host) || Number(!!b.video) - Number(!!a.video)),
);

// ——— Présents et mains levées ———
const hands = computed(() =>
    people.value
        .filter((person) => (person.id === props.me.id ? mine.hand : presences.get(person.id)?.hand))
        .sort((a, b) => (presences.get(a.id)?.hand ?? 0) - (presences.get(b.id)?.hand ?? 0)),
);
const toggleHand = () => (mine.hand = mine.hand ? null : Date.now());
watch(
    () => hands.value.length,
    (count, before) => {
        const last = hands.value.at(-1);

        if (isHost && count > before && last) {
            toast(t(':name lève la main', { name: last.name }));
        }
    },
);
const rooms = computed(() => [...new Set(Object.values(state.breakouts))].sort((a, b) => a - b));
const isSplitting = ref(false);

// ——— Discussion ———
const panel = ref<'people' | 'chat'>('people');
const unread = ref(0);
const draft = ref('');
const log = ref<HTMLElement>();
watch(
    () => room.messages.value.length,
    async (count, before) => {
        if (panel.value !== 'chat' && count > before) {
            unread.value += count - before;
        }

        await nextTick();
        log.value?.scrollTo({ top: log.value.scrollHeight });
    },
);
watch(panel, async (value) => {
    if (value === 'chat') {
        unread.value = 0;
        await nextTick();
        log.value?.scrollTo({ top: log.value.scrollHeight });
    }
});
const say = () => {
    const body = draft.value.trim();
    draft.value = '';

    return body ? guarded(() => room.say(body)) : undefined;
};
</script>

<template>
    <Head :title="session.title" />
    <Toaster position="top-center" />

    <!-- Avant d'entrer, ou une fois la classe terminée -->
    <div v-if="!isIn || state.state === 'ended'" class="flex min-h-svh items-center justify-center seyes p-4">
        <div class="w-full max-w-lg border border-rule-strong bg-paper p-6 sm:p-8">
            <Link :href="back"><AppLogo /></Link>
            <h1 class="mt-6 text-2xl leading-tight font-bold">{{ session.title }}</h1>
            <p class="mt-1 text-ink-soft">
                {{
                    $join(
                        session.course.title,
                        session.host,
                        session.group,
                        formatDateTime(session.starts_at),
                        formatDuration(session.duration_min),
                    )
                }}
            </p>

            <template v-if="state.state === 'ended'">
                <p class="mt-6 font-medium">{{ $t('La classe est terminée.') }}</p>
                <p v-if="recorder.status.value === 'sending'" class="mt-2 text-ink-soft" role="status">
                    {{
                        $t("Envoi de l'enregistrement : :percent %. Gardez cette page ouverte.", {
                            percent: recorder.percent.value,
                        })
                    }}
                </p>
                <p v-else-if="recorder.status.value === 'sent'" class="mt-2 text-pen-green" role="status">
                    {{ $t("L'enregistrement est publié dans le cours.") }}
                </p>
                <StreamVideo v-if="recording" v-bind="recording" class="mt-4" />
                <Button class="mt-6" as-child><Link :href="back">{{ $t('Retour au cours') }}</Link></Button>
            </template>
            <template v-else-if="state.state === 'live'">
                <label v-if="session.is_recorded && !isHost" class="mt-6 flex items-start gap-3">
                    <Checkbox v-model="consents" class="mt-1" />
                    <span
                        >{{ $t("J'accepte que ma voix et mon image soient enregistrées.") }}
                        <span class="block text-sm text-ink-soft">{{
                            $t('Sans votre accord, vous suivez la classe micro et caméra coupés.')
                        }}</span></span
                    >
                </label>
                <Button size="lg" class="mt-6" @click="guarded(() => room.enter(consents))">{{
                    $t('Entrer en classe')
                }}</Button>
                <p class="mt-3 text-sm text-ink-soft">
                    {{ $t('Votre micro et votre caméra sont éteints en entrant.') }}
                </p>
            </template>
            <template v-else-if="isHost">
                <p class="mt-6 text-ink-soft">
                    {{ $t("Les apprenants attendent dans l'entrée tant que vous n'ouvrez pas.") }}
                </p>
                <Button size="lg" class="mt-4" @click="open">{{ $t('Ouvrir la salle') }}</Button>
            </template>
            <template v-else>
                <p class="mt-6 font-medium" role="status">
                    {{ $t(":name n'a pas encore ouvert la salle.", { name: session.host }) }}
                </p>
                <p class="text-ink-soft">{{ $t("Cette page s'ouvrira d'elle-même.") }}</p>
            </template>
        </div>
    </div>

    <div v-else class="flex h-svh min-h-140 flex-col bg-paper">
        <header class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-rule-strong px-4 py-2">
            <h1 class="min-w-0 truncate text-lg font-bold">{{ session.title }}</h1>
            <StatusTag v-if="room.isRecording.value" tone="red"
                ><Circle class="fill-current" />{{ $t('Enregistrement en cours') }}</StatusTag
            >
            <StatusTag v-if="hasBreakouts" tone="blue">{{
                myRoom === 0 ? $t('Salle commune') : $t('Salle :n', { n: myRoom })
            }}</StatusTag>
            <span class="ms-auto text-sm text-ink-soft tabular">{{ formatClock(elapsed) }}</span>
            <span class="flex items-center gap-1.5 text-sm text-ink-soft"
                ><span class="size-2 rounded-full" :class="isLive ? 'bg-pen-green' : 'bg-pen-red'" />{{
                    isLive ? $t('En direct') : $t('Connexion perdue, nouvel essai…')
                }}</span
            >
        </header>

        <div class="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <main class="flex min-h-0 flex-col gap-3 p-3 sm:p-4">
                <div
                    v-if="sharing.length"
                    class="flex flex-wrap gap-1"
                    role="tablist"
                    :aria-label="$t('Ce qui est affiché')"
                >
                    <button
                        v-for="item in [{ id: 'board' as const, name: $t('Tableau') }, ...sharing]"
                        :key="item.id"
                        type="button"
                        role="tab"
                        :aria-selected="stage === item.id"
                        class="rounded-md px-3 py-1.5 text-sm hover:bg-secondary aria-selected:bg-tint aria-selected:font-medium aria-selected:text-pen-blue"
                        @click="stage = item.id"
                    >
                        {{ item.name }}
                    </button>
                </div>
                <VideoTile
                    v-if="shown"
                    :key="shown.stream.id"
                    class="min-h-0 flex-1 bg-black!"
                    fit="contain"
                    :name="shown.name"
                    :video="shown.stream"
                    :is-muted="false"
                    :has-hand="false"
                />
                <Board
                    v-else
                    class="flex-1"
                    :strokes="room.strokes.value"
                    :drafts="[...room.drafts.values()]"
                    :me="me.id"
                    :can-draw="canDraw"
                    :can-clear="isHost"
                    @progress="onStroke"
                    @save="(stroke) => guarded(() => room.saveStroke(stroke))"
                    @erase="(ids) => guarded(() => room.eraseStrokes(ids))"
                />
                <div class="flex shrink-0 gap-2 overflow-x-auto pb-1" :aria-label="$t('Personnes dans la salle')">
                    <VideoTile
                        class="h-24 w-40 shrink-0"
                        :name="$t('Vous')"
                        :initials="me.name"
                        :video="media.camera.value"
                        :is-muted="!mine.mic"
                        :has-hand="mine.hand !== null"
                        is-me
                    />
                    <VideoTile
                        v-for="tile in tiles"
                        :key="tile.person.id"
                        class="h-24 w-40 shrink-0"
                        :name="tile.person.name"
                        :video="tile.video"
                        :audio="tile.audio"
                        :is-muted="tile.isMuted"
                        :has-hand="tile.hand !== null"
                    />
                </div>
            </main>

            <aside
                class="flex min-h-0 flex-col border-s border-rule-strong max-lg:max-h-72 max-lg:border-s-0 max-lg:border-t"
            >
                <div class="flex border-b">
                    <button
                        v-for="item in [
                            { key: 'people' as const, label: $t('Présents'), count: people.length },
                            { key: 'chat' as const, label: $t('Discussion'), count: unread },
                        ]"
                        :key="item.key"
                        type="button"
                        class="flex-1 border-b-2 border-transparent px-3 py-2.5 text-sm font-medium aria-pressed:border-pen-blue aria-pressed:text-pen-blue"
                        :aria-pressed="panel === item.key"
                        @click="panel = item.key"
                    >
                        {{ item.label }} <span v-if="item.count" class="ms-1 tabular">{{ item.count }}</span>
                    </button>
                </div>

                <ul v-if="panel === 'people'" class="min-h-0 flex-1 overflow-y-auto">
                    <li v-for="person in people" :key="person.id" class="flex items-center gap-2 border-b px-4 py-2.5">
                        <span class="min-w-0 flex-1 truncate">
                            {{ person.name }}
                            <span v-if="person.is_host" class="text-sm text-ink-soft">{{ $t('Formateur') }}</span>
                            <span v-if="hasBreakouts && !person.is_host" class="block text-sm text-ink-soft">{{
                                $t('Salle :n', { n: room.roomOf(person) })
                            }}</span>
                        </span>
                        <Hand
                            v-if="person.id === me.id ? mine.hand : presences.get(person.id)?.hand"
                            class="size-5 fill-marker text-ink"
                            :aria-label="$t('Main levée')"
                        />
                        <component
                            :is="(person.id === me.id ? mine.mic : presences.get(person.id)?.mic) ? Mic : MicOff"
                            class="size-4 text-ink-soft"
                            aria-hidden="true"
                        />
                    </li>
                </ul>
                <template v-else>
                    <ol ref="log" class="min-h-0 flex-1 space-y-3 overflow-y-auto p-4" aria-live="polite">
                        <li v-if="room.messages.value.length === 0" class="text-sm text-ink-soft">
                            {{ $t('Aucun message. Tout le monde dans la salle voit ce que vous écrivez.') }}
                        </li>
                        <li v-for="message in room.messages.value" :key="message.id">
                            <p class="text-sm">
                                <span class="font-medium" :class="{ 'text-pen-blue': message.user_id === me.id }">{{
                                    message.author
                                }}</span>
                                <span class="ms-2 text-xs text-ink-soft tabular">{{
                                    formatTime(message.created_at)
                                }}</span>
                            </p>
                            <p dir="auto" class="[overflow-wrap:anywhere] whitespace-pre-line">{{ message.body }}</p>
                        </li>
                    </ol>
                    <form class="flex gap-2 border-t p-3" @submit.prevent="say">
                        <Input
                            v-model="draft"
                            maxlength="1000"
                            :aria-label="$t('Message')"
                            :placeholder="$t('Écrire à la salle')"
                        />
                        <Button type="submit" size="icon" :aria-label="$t('Envoyer')" :disabled="!draft.trim()"
                            ><Send class="rtl:rotate-180"
                        /></Button>
                    </form>
                </template>
            </aside>
        </div>

        <footer
            class="flex flex-wrap items-center justify-center gap-2 border-t border-rule-strong bg-tint px-4 py-2.5"
        >
            <Button
                :variant="mine.mic ? 'default' : 'outline'"
                :disabled="!canSpeak"
                :aria-pressed="mine.mic"
                @click="media.toggleMic()"
                ><component :is="mine.mic ? Mic : MicOff" /><span class="max-sm:sr-only">{{
                    $t('Micro')
                }}</span></Button
            >
            <Button
                :variant="mine.camera ? 'default' : 'outline'"
                :disabled="!canSpeak"
                :aria-pressed="mine.camera !== null"
                @click="media.toggleCamera()"
                ><component :is="mine.camera ? Video : VideoOff" /><span class="max-sm:sr-only">{{
                    $t('Caméra')
                }}</span></Button
            >
            <Button
                :variant="mine.screen ? 'default' : 'outline'"
                :aria-pressed="mine.screen !== null"
                @click="media.toggleScreen()"
                ><MonitorUp /><span class="max-sm:sr-only">{{
                    mine.screen ? $t('Arrêter le partage') : $t("Partager l'écran")
                }}</span></Button
            >
            <Button
                v-if="!isHost"
                :variant="mine.hand ? 'default' : 'outline'"
                :aria-pressed="mine.hand !== null"
                @click="toggleHand"
                ><Hand /><span class="max-sm:sr-only">{{
                    mine.hand ? $t('Baisser la main') : $t('Lever la main')
                }}</span></Button
            >
            <template v-if="isHost">
                <Button
                    variant="outline"
                    :aria-pressed="state.learners_can_draw"
                    @click="guarded(() => room.configure({ learners_can_draw: !state.learners_can_draw }))"
                    ><PencilOff /><span class="max-md:sr-only">{{
                        state.learners_can_draw ? $t('Réserver le tableau') : $t('Tableau pour tous')
                    }}</span></Button
                >
                <Button v-if="!hasBreakouts" variant="outline" @click="isSplitting = true"
                    ><Users /><span class="max-md:sr-only">{{ $t('Sous-groupes') }}</span></Button
                >
                <template v-else>
                    <NativeSelect v-model="mine.room" class="w-40" :aria-label="$t('Aller dans une salle')">
                        <option :value="0">{{ $t('Salle commune') }}</option>
                        <option v-for="n in rooms" :key="n" :value="n">{{ $t('Salle :n', { n }) }}</option>
                    </NativeSelect>
                    <Button
                        variant="outline"
                        @click="guarded(() => room.configure({ breakouts: null }).then(() => (mine.room = 0)))"
                        >{{ $t('Réunir tout le monde') }}</Button
                    >
                </template>
                <Button
                    v-if="session.is_recorded && recorder.status.value === 'idle'"
                    variant="outline"
                    @click="recorder.start"
                    ><Circle /><span class="max-md:sr-only">{{ $t('Enregistrer la classe') }}</span></Button
                >
                <ConfirmButton
                    variant="destructive"
                    :title="$t('Terminer la classe ?')"
                    :description="$t('Tout le monde sort de la salle. La feuille de présence est prête aussitôt.')"
                    :action="$t('Terminer la classe')"
                    @confirm="finish"
                    ><PhoneOff />{{ $t('Terminer') }}</ConfirmButton
                >
            </template>
            <Button v-else variant="outline" @click="leave"
                ><LogOut class="rtl:rotate-180" />{{ $t('Quitter') }}</Button
            >
            <p
                v-if="media.errors.mic || media.errors.camera"
                class="w-full text-center text-sm text-pen-red"
                role="alert"
            >
                {{
                    $t("Le navigateur n'a pas accès au micro ou à la caméra. Autorisez-les près de la barre d'adresse.")
                }}
            </p>
        </footer>

        <BreakoutDialog
            v-if="isHost"
            v-model:open="isSplitting"
            :people="people.filter((person) => !person.is_host)"
            @split="(breakouts) => guarded(() => room.configure({ breakouts }))"
        />
    </div>
</template>
