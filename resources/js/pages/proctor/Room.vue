<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Clock, Megaphone, TriangleAlert, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatClock, formatDateTime, formatDuration, formatTime } from '@/lib/format';
import { HttpError } from '@/lib/http';
import { t } from '@/lib/i18n';
import SeatCard from '@/proctor/SeatCard.vue';
import type { Incident, RoomState, Seat } from '@/proctor/useRoom';
import { useRoom } from '@/proctor/useRoom';
import manage from '@/routes/manage';
import proctor from '@/routes/proctor';
import type { RoomSummary } from '@/types';

/** Plan de salle : une case par table, qui change en direct. Le tableau noir porte les annonces (C6). */
const props = defineProps<{ room: RoomSummary; state: RoomState }>();

// Le responsable arrive de la page Examens, le surveillant de la liste de ses salles.
const roles = usePage().props.auth.user!.roles;
const back =
    roles.includes('proctor') || roles.includes('trainer')
        ? { label: "Salles d'examen", href: proctor.dashboard() }
        : { label: 'Examens', href: manage.exams.index() };

const lastEvent = ref('');
const { seats, messages, flashing, counts, isLive, isOffline, elapsed, remaining, send } = useRoom(
    props.room.id,
    props.state,
    (seat, incident) => {
        lastEvent.value = `${seat.name} : ${t(incident.label)}`;
    },
);

const selectedId = ref<number | null>(null);
const selected = computed(() => seats.value.find((seat) => seat.id === selectedId.value) ?? null);
const freeSeats = computed(() => Math.max(0, Math.min(props.room.capacity, 60) - seats.value.length));

/** Journal de la salle, du plus récent au plus ancien. */
const journal = computed(() =>
    seats.value
        .flatMap((seat) => seat.incidents.map((incident) => ({ seat, incident })))
        .sort((a, b) => b.incident.id - a.incident.id)
        .slice(0, 40),
);
const detail = (incident: Incident) =>
    incident.type === 'offline' && incident.details?.duration_s
        ? t('pendant :time', { time: formatClock(Number(incident.details.duration_s)) })
        : '';

const timeFor = ref<Seat | 'room' | null>(null);
const minutes = ref(5);
const reason = ref('');
const isWriting = ref(false);
const body = ref('');
const submitReason = ref('');
const isBusy = ref(false);

async function act(url: string, data: object, done: string) {
    isBusy.value = true;

    try {
        await send(url, data);
        toast.success(done);

        return true;
    } catch (error) {
        toast.error(error instanceof HttpError ? error.message : t('Réseau coupé. Réessayez.'));

        return false;
    } finally {
        isBusy.value = false;
    }
}

async function addTime() {
    const target = timeFor.value;
    const seat = target === 'room' ? null : target;
    const time = formatDuration(minutes.value);
    const ok = await act(
        proctor.rooms.time.url(props.room.id),
        { minutes: minutes.value, attempt_id: seat?.id, reason: reason.value || null },
        seat ? t(':time ajoutées à :name', { time, name: seat.name }) : t(':time ajoutées à toute la salle', { time }),
    );

    if (ok) {
        timeFor.value = null;
        reason.value = '';
    }
}

async function post() {
    if (await act(proctor.rooms.message.url(props.room.id), { body: body.value }, t('Annonce envoyée à la salle'))) {
        isWriting.value = false;
        body.value = '';
    }
}

const collecting = ref<Seat | null>(null);
const collect = async () => {
    const seat = collecting.value!;

    if (
        await act(
            proctor.rooms.submit.url(props.room.id),
            { attempt_id: seat.id, reason: submitReason.value },
            t('Copie de :name ramassée', { name: seat.name }),
        )
    ) {
        submitReason.value = '';
        collecting.value = null;
    }
};
</script>

<template>
    <Head :title="`${room.name}, ${room.evaluation.title}`" />
    <div class="mb-4 flex flex-wrap items-center gap-x-6 gap-y-3">
        <div class="min-w-0 flex-1">
            <Link :href="back.href" class="inline-flex items-center gap-1.5 text-sm text-ink-soft hover:text-pen-blue"
                ><ArrowLeft class="size-4 rtl:rotate-180" aria-hidden="true" />{{ $t(back.label) }}</Link
            >
            <h1 class="text-2xl leading-tight font-bold tracking-tight">{{ room.evaluation.title }}</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <Button variant="outline" @click="isWriting = true"><Megaphone />{{ $t('Écrire au tableau') }}</Button>
            <Button :disabled="counts.composing + counts.offline === 0" @click="timeFor = 'room'"
                ><Clock />{{ $t('Ajouter du temps à la salle') }}</Button
            >
        </div>
    </div>

    <!-- Le tableau noir : la salle, et la dernière annonce telle que les candidats la voient -->
    <div
        class="flex flex-wrap items-center justify-between gap-x-8 gap-y-1 border-4 border-[#8a6a3f] bg-[#15201c] px-5 py-3 text-[#eef3ec] sm:px-7"
    >
        <p class="hand text-2xl">{{ room.name }}</p>
        <p
            class="min-w-0 flex-1 text-center"
            :class="messages.length ? 'hand text-lg text-[#f3cf74]' : 'text-sm text-[#a9bab0]'"
        >
            {{ messages[0]?.body ?? $t("Vos annonces s'affichent ici et sur l'écran des candidats.") }}
        </p>
        <p class="text-sm text-[#a9bab0]">
            {{ $t('fermeture :date', { date: formatDateTime(room.evaluation.closes_at) }) }}
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-x-8 gap-y-2 border-b border-rule-strong py-4">
        <dl class="flex flex-wrap items-center gap-x-8 gap-y-2">
            <div
                v-for="item in [
                    { label: $t('composent'), value: counts.composing, isAlert: false },
                    { label: $t('hors ligne'), value: counts.offline, isAlert: counts.offline > 0 },
                    { label: $t('copies remises'), value: counts.submitted, isAlert: false },
                    { label: $t('incidents'), value: counts.incidents, isAlert: false },
                ]"
                :key="item.label"
                class="flex items-baseline gap-2"
            >
                <dt class="order-last text-ink-soft">{{ item.label }}</dt>
                <dd class="text-2xl font-bold" :class="{ 'text-pen-red': item.isAlert }">{{ item.value }}</dd>
            </div>
        </dl>
        <p class="ms-auto flex items-center gap-2 text-sm text-ink-soft">
            <span class="size-2 rounded-full" :class="isLive ? 'bg-pen-green' : 'bg-pen-amber'" aria-hidden="true" />{{
                isLive ? $t('En direct') : $t('Actualisé toutes les 5 secondes')
            }}
        </p>
    </div>
    <p class="sr-only" aria-live="polite">{{ lastEvent }}</p>

    <div class="mt-6 grid grid-cols-1 gap-x-8 gap-y-10 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <ol class="grid auto-rows-fr grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] content-start gap-3">
            <li v-for="seat in seats" :key="seat.id">
                <SeatCard
                    :seat="seat"
                    :is-offline="isOffline(seat)"
                    :offline-for="elapsed(seat.last_seen_at)"
                    :remaining="remaining(seat)"
                    :is-flashing="flashing.has(seat.id)"
                    :is-selected="seat.id === selectedId"
                    @click="selectedId = seat.id === selectedId ? null : seat.id"
                />
            </li>
            <li
                v-for="n in freeSeats"
                :key="`free-${n}`"
                class="min-h-29 border border-rule px-3 py-2 text-xs text-ink-soft"
                aria-hidden="true"
            >
                {{ seats.length + n }}
            </li>
        </ol>

        <aside class="xl:sticky xl:top-6 xl:self-start">
            <section v-if="selected" class="border-2 border-ink p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg leading-tight font-bold">{{ selected.name }}</h2>
                        <p class="text-sm text-ink-soft">
                            {{ $join(selected.registration_number, $t('place :n', { n: selected.seat })) }}
                        </p>
                    </div>
                    <button type="button" :aria-label="$t('Fermer')" @click="selectedId = null">
                        <X class="size-5" />
                    </button>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-y-2 text-sm">
                    <dt class="text-ink-soft">{{ $t('Début') }}</dt>
                    <dd class="text-end">{{ formatTime(selected.started_at) }}</dd>
                    <template v-if="selected.status === 'in_progress'">
                        <dt class="text-ink-soft">{{ $t('Fin') }}</dt>
                        <dd class="text-end">{{ selected.deadline_at ? formatTime(selected.deadline_at) : '–' }}</dd>
                        <dt class="text-ink-soft">{{ $t('Temps restant') }}</dt>
                        <dd class="text-end font-bold tabular" dir="ltr">
                            {{ formatClock(remaining(selected) ?? 0) }}
                        </dd>
                    </template>
                    <template v-else
                        ><dt class="text-ink-soft">{{ $t('Remise') }}</dt>
                        <dd class="text-end">{{ formatTime(selected.submitted_at!) }}</dd></template
                    >
                    <dt class="text-ink-soft">{{ $t('Réponses') }}</dt>
                    <dd class="text-end">
                        {{ $t(':done sur :total', { done: selected.answered, total: selected.total }) }}
                    </dd>
                    <template v-if="selected.extra_time_percent"
                        ><dt class="text-ink-soft">{{ $t('Aménagement') }}</dt>
                        <dd class="text-end">+{{ selected.extra_time_percent }} %</dd></template
                    >
                </dl>
                <div v-if="selected.status === 'in_progress'" class="mt-4 flex flex-wrap gap-2">
                    <Button size="sm" @click="timeFor = selected"><Clock />{{ $t('Ajouter du temps') }}</Button>
                    <Button size="sm" variant="outline" @click="collecting = selected">{{
                        $t('Ramasser la copie')
                    }}</Button>
                </div>
                <h3 class="mt-5 border-t pt-4 font-bold">
                    {{ $tn(selected.incidents.length, ':count incident', ':count incidents') }}
                </h3>
                <ul class="mt-1 max-h-60 overflow-y-auto text-sm">
                    <li v-for="incident in selected.incidents" :key="incident.id" class="flex gap-3 py-1">
                        <span class="text-ink-soft tabular">{{ formatTime(incident.created_at, true) }}</span
                        ><span>{{ $t(incident.label) }} {{ detail(incident) }}</span>
                    </li>
                </ul>
            </section>

            <section v-else>
                <h2 class="flex items-center gap-2 text-lg font-bold">
                    <TriangleAlert class="size-5 text-pen-red" aria-hidden="true" />{{ $t('Journal') }}
                </h2>
                <p v-if="journal.length === 0" class="mt-2 text-ink-soft">
                    {{ $t("Rien à signaler. Les sorties d'onglet, copies et coupures s'afficheront ici.") }}
                </p>
                <ul v-else class="mt-3 max-h-[60vh] overflow-y-auto border-t border-rule-strong">
                    <li v-for="{ seat, incident } in journal" :key="incident.id" class="border-b">
                        <button
                            type="button"
                            class="flex w-full gap-3 px-1 py-2 text-start text-sm hover:bg-tint"
                            @click="selectedId = seat.id"
                        >
                            <span class="text-ink-soft tabular">{{ formatTime(incident.created_at) }}</span>
                            <span
                                ><strong>{{ seat.name }}</strong><br />{{ $t(incident.label) }}
                                {{ detail(incident) }}</span
                            >
                        </button>
                    </li>
                </ul>
            </section>
        </aside>
    </div>

    <Dialog :open="timeFor !== null" @update:open="timeFor = null">
        <DialogContent>
            <form class="grid gap-5" @submit.prevent="addTime">
                <DialogHeader>
                    <DialogTitle>{{
                        timeFor === 'room'
                            ? $t('Ajouter du temps à toute la salle')
                            : $t('Ajouter du temps à :name', { name: timeFor?.name ?? '' })
                    }}</DialogTitle>
                    <DialogDescription>{{
                        $t('La minuterie des candidats change aussitôt, et ils en sont prévenus.')
                    }}</DialogDescription>
                </DialogHeader>
                <div class="flex gap-2" role="radiogroup" :aria-label="$t('Minutes')">
                    <button
                        v-for="value in [5, 10, 15, 30]"
                        :key="value"
                        type="button"
                        role="radio"
                        :aria-checked="minutes === value"
                        class="h-12 flex-1 border-2 border-rule-strong font-bold aria-checked:border-pen-blue aria-checked:bg-pen-blue-soft"
                        @click="minutes = value"
                    >
                        {{ $t(':count min', { count: value }) }}
                    </button>
                </div>
                <Field
                    :label="$t('Motif')"
                    for="reason"
                    :hint="$t('Inscrit au journal, par exemple : coupure d\'électricité.')"
                    ><Input id="reason" v-model="reason" maxlength="255"
                /></Field>
                <DialogFooter
                    ><Button type="submit" :disabled="isBusy">{{
                        $t('Ajouter :time', { time: formatDuration(minutes) })
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>

    <Dialog :open="collecting !== null" @update:open="collecting = null">
        <DialogContent>
            <form class="grid gap-5" @submit.prevent="collect">
                <DialogHeader
                    ><DialogTitle>{{
                        $t('Ramasser la copie de :name ?', { name: collecting?.name ?? '' })
                    }}</DialogTitle
                    ><DialogDescription>{{
                        $t('Ses réponses sont gardées, mais il ne pourra plus rien écrire.')
                    }}</DialogDescription></DialogHeader
                >
                <Field :label="$t('Motif')" for="collect-reason" :hint="$t('Inscrit au journal et transmis au jury.')"
                    ><Input id="collect-reason" v-model="submitReason" v-focus required maxlength="255"
                /></Field>
                <DialogFooter
                    ><Button type="button" variant="ghost" @click="collecting = null">{{ $t('Annuler') }}</Button
                    ><Button type="submit" variant="destructive" :disabled="isBusy">{{
                        $t('Ramasser la copie')
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="isWriting">
        <DialogContent>
            <form class="grid gap-5" @submit.prevent="post">
                <DialogHeader
                    ><DialogTitle>{{ $t('Écrire au tableau') }}</DialogTitle
                    ><DialogDescription>{{
                        $t("L'annonce s'affiche sur la copie de tous les candidats de la salle.")
                    }}</DialogDescription></DialogHeader
                >
                <Textarea
                    v-model="body"
                    v-focus
                    required
                    maxlength="500"
                    :aria-label="$t('Annonce')"
                    :placeholder="$t('Erratum, question 4 : lire « au moins un » au lieu de « un ».')"
                />
                <DialogFooter
                    ><Button type="submit" :disabled="isBusy">{{ $t('Envoyer à la salle') }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
