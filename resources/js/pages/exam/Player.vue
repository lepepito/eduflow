<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Flag, Megaphone, TriangleAlert, X } from '@lucide/vue';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CopyRow from '@/components/CopyRow.vue';
import QuestionInput from '@/components/questions/QuestionInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Toaster } from '@/components/ui/sonner';
import QuestionNav from '@/exam/QuestionNav.vue';
import SaveStatus from '@/exam/SaveStatus.vue';
import type { RoomMessage, ServerClock } from '@/exam/useAnswerQueue';
import { useAnswerQueue } from '@/exam/useAnswerQueue';
import { useIncidentReporter } from '@/exam/useIncidentReporter';
import { useSecureMode } from '@/exam/useSecureMode';
import { useServerClock } from '@/exam/useServerClock';
import { echo } from '@/lib/echo';
import { formatClock, formatDuration, formatTime } from '@/lib/format';
import { http } from '@/lib/http';
import { t } from '@/lib/i18n';
import exam from '@/routes/exam';
import learn from '@/routes/learn';
import type { AnswerValue, Question } from '@/types';

/**
 * La copie d'examen. Trois règles la gouvernent :
 *   le serveur donne l'heure et l'échéance, le navigateur ne fait que les afficher ;
 *   une réponse est écrite sur l'appareil avant d'être envoyée ;
 *   le WebSocket accélère les nouvelles, mais tout arrive aussi par les appels réguliers.
 */
const props = defineProps<{
    evaluation: {
        id: number;
        title: string;
        kind: string;
        instructions: string | null;
        secure_mode: boolean;
        course: { title: string; code: string; slug: string };
    };
    attempt: {
        id: number;
        room_id: number | null;
        seat: string | null;
        started_at: string;
        room: string | null;
        extra_time_percent: number;
    };
    questions: Question[];
    state: ServerClock & {
        answers: { question_id: number; value: AnswerValue; seq: number }[];
        messages: RoomMessage[];
    };
}>();

const user = computed(() => usePage().props.auth.user!);
const { deadline, remaining, now, sync } = useServerClock(props.state.server_now, props.state.deadline_at);
const { report, drain } = useIncidentReporter(props.attempt.id, now);
const { isFullscreen, lastIncident, enterFullscreen } = useSecureMode(props.evaluation.secure_mode, report);

// Annonces du surveillant : reçues par WebSocket ou par l'appel régulier, affichées une seule fois.
const messages = ref<RoomMessage[]>(props.state.messages);
const lastMessageId = () => Math.max(0, ...messages.value.map((message) => message.id));
const receive = (incoming: RoomMessage[]) => {
    const fresh = incoming.filter((message) => !messages.value.some((known) => known.id === message.id));
    messages.value = [...messages.value, ...fresh];
};
const dismissed = reactive(new Set<number>(props.state.messages.map((message) => message.id)));
const openMessages = computed(() => messages.value.filter((message) => !dismissed.has(message.id)));

function applyClock(clock: ServerClock, sentAt?: number) {
    sync(clock.server_now, sentAt);

    if (clock.deadline_at !== deadline.value) {
        const added =
            deadline.value && clock.deadline_at
                ? Math.round((Date.parse(clock.deadline_at) - Date.parse(deadline.value)) / 60000)
                : 0;
        deadline.value = clock.deadline_at;

        if (added > 0) {
            toast.success(t('Le surveillant vous accorde :time de plus.', { time: formatDuration(added) }), {
                duration: 10000,
            });
        }
    }

    if (clock.status !== 'in_progress') {
        leaveExam();
    }
}

const queue = useAnswerQueue({
    attemptId: props.attempt.id,
    answers: props.state.answers,
    lastMessageId,
    now,
    onResponse: (response, sentAt) => {
        receive(response.messages);
        applyClock(response, sentAt);
    },
    onReconnected: (since) => {
        const seconds = Math.round((now() - since) / 1000);
        toast.success(t('Réseau rétabli. Toutes vos réponses sont enregistrées.'));

        if (seconds >= 5) {
            report('offline', { duration_s: seconds });
        }

        void drain();
    },
    onClosed: () => leaveExam(),
});

const answered = computed(
    () => new Set(props.questions.filter((question) => queue.values.get(question.id)).map((question) => question.id)),
);
const offlineFor = ref(0);
let offlineTimer = 0;
watch(queue.isOnline, (online) => {
    window.clearInterval(offlineTimer);
    offlineFor.value = 0;

    if (!online) {
        offlineTimer = window.setInterval(() => offlineFor.value++, 1000);
    }
});

// Questions marquées « à revoir » : un repère personnel, qui reste dans ce navigateur.
const flagKey = `exam-flags-${props.attempt.id}`;
const flagged = reactive(new Set<number>(JSON.parse(sessionStorage.getItem(flagKey) ?? '[]')));
const toggleFlag = (id: number) => {
    if (!flagged.delete(id)) {
        flagged.add(id);
    }

    sessionStorage.setItem(flagKey, JSON.stringify([...flagged]));
};

const current = ref<number | null>(null);
let observer: IntersectionObserver | null = null;
const go = (question: Question) =>
    document.getElementById(`q-${question.id}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });

const upload = async (file: File) => {
    const body = new FormData();
    body.append('file', file);
    const { media_id, name } = await http<{ media_id: number; name: string }>(
        'POST',
        exam.file.url(props.attempt.id),
        body,
    );

    return { media_id, name };
};

// Remise de la copie.
const isConfirming = ref(false);
const isSubmitting = ref(false);
const isOver = computed(() => remaining.value === 0);
const isLocked = computed(() => isOver.value || isSubmitting.value);
const empty = computed(() => props.questions.filter((question) => !answered.value.has(question.id)));
let hasLeft = false;

function leaveExam() {
    if (hasLeft) {
        return;
    }

    hasLeft = true;
    queue.stop();
    void queue.clearLocal();
    sessionStorage.removeItem(flagKey);
    router.visit(learn.attempts.show.url(props.attempt.id), { replace: true });
}

async function submit() {
    isSubmitting.value = true;

    // On attend que la file soit vide : une copie n'est jamais remise avec des réponses encore sur l'appareil.
    while (!hasLeft) {
        await queue.flush();

        if (queue.pendingCount.value === 0 && queue.isOnline.value) {
            try {
                await http('POST', exam.submit.url(props.attempt.id), undefined, { timeout: 10000 });
                leaveExam();

                return;
            } catch {
                // Réseau de nouveau coupé, ou copie déjà fermée : la prochaine sauvegarde tranchera.
            }
        }

        await new Promise((resolve) => window.setTimeout(resolve, 1500));
    }
}
watch(isOver, (over) => over && !isSubmitting.value && void submit());

// Annonce les paliers de temps aux lecteurs d'écran, sans les interrompre à chaque seconde.
const timeAlert = ref('');
watch(remaining, (seconds) => {
    if (seconds !== null && [600, 300, 60].includes(seconds)) {
        timeAlert.value = t('Il reste :time.', { time: formatDuration(seconds / 60) });
    }
});

const incidentTexts: Record<string, string> = {
    tab_hidden: 'Vous avez quitté cette page. Le surveillant en est informé.',
    window_blur: 'Une autre fenêtre a pris le focus. Le surveillant en est informé.',
    fullscreen_exit: 'Vous avez quitté le plein écran. Le surveillant en est informé.',
    copy: "La copie est bloquée pendant l'épreuve. La tentative est signalée.",
    paste: "Le collage est bloqué pendant l'épreuve. La tentative est signalée.",
    context_menu: "Le clic droit est bloqué pendant l'épreuve.",
};
const warning = ref<string | null>(null);
watch(lastIncident, (type) => type && showWarning(incidentTexts[type]));
function showWarning(text: string) {
    warning.value = text;
    lastIncident.value = null;
}

onMounted(() => {
    const channel = echo().private(`attempt.${props.attempt.id}`);
    channel.listen('.deadline', (event: { deadline_at: string; server_now: string }) =>
        applyClock({ status: 'in_progress', ...event }),
    );
    channel.listen('.closed', () => void queue.flush().finally(leaveExam));

    if (props.attempt.room_id !== null) {
        echo()
            .private(`exam-room.${props.attempt.room_id}`)
            .listen('.message', (message: RoomMessage) => receive([message]));
    }

    observer = new IntersectionObserver(
        (entries) => {
            const visible = entries.find((entry) => entry.isIntersecting);

            if (visible) {
                current.value = Number((visible.target as HTMLElement).dataset.question);
            }
        },
        { rootMargin: '-25% 0px -65% 0px' },
    );
    document.querySelectorAll('[data-question]').forEach((element) => observer!.observe(element));
});
onUnmounted(() => {
    observer?.disconnect();
    window.clearInterval(offlineTimer);
    echo().leave(`attempt.${props.attempt.id}`);

    if (props.attempt.room_id !== null) {
        echo().leave(`exam-room.${props.attempt.room_id}`);
    }
});
</script>

<template>
    <Head :title="evaluation.title" />
    <div class="min-h-svh bg-paper seyes pb-16" :class="{ 'select-none': evaluation.secure_mode }">
        <header class="sticky top-0 z-20 border-b border-rule-strong bg-paper">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-1.5 px-4 py-2.5">
                <div class="min-w-0 flex-1 basis-40">
                    <p class="truncate font-bold">{{ evaluation.title }}</p>
                    <SaveStatus
                        :is-online="queue.isOnline.value"
                        :pending="queue.pendingCount.value"
                        :saved-at="queue.savedAt.value"
                        :offline-for="offlineFor"
                    />
                </div>
                <p v-if="remaining !== null" class="text-end leading-tight">
                    <span
                        class="inline-block rounded-sm px-2 font-mono text-3xl font-semibold tabular"
                        :class="remaining <= 300 ? 'bg-pen-red-soft text-pen-red' : ''"
                        dir="ltr"
                        role="timer"
                        :aria-label="$t('Temps restant')"
                        >{{ formatClock(remaining) }}</span
                    >
                </p>
                <Button size="lg" :disabled="isLocked" @click="isConfirming = true">{{
                    $t('Remettre la copie')
                }}</Button>
            </div>
            <p class="sr-only" aria-live="assertive">{{ timeAlert }}</p>
        </header>

        <div class="mx-auto grid max-w-6xl grid-cols-1 gap-6 px-0 pt-6 sm:px-4 lg:grid-cols-[minmax(0,1fr)_15rem]">
            <main class="border-y border-rule-strong bg-paper sm:border">
                <!-- Le cartouche de la copie -->
                <div class="grid grid-cols-1 border-b border-rule-strong sm:grid-cols-2">
                    <dl class="flex items-baseline gap-3 px-5 pt-4 sm:py-4">
                        <dt class="text-sm text-ink-soft">{{ $t('Nom') }}</dt>
                        <dd class="hand text-xl leading-tight text-pen-blue">{{ user.name }}</dd>
                    </dl>
                    <dl
                        class="flex flex-wrap items-baseline gap-x-6 px-5 py-4 text-sm sm:border-s sm:border-rule-strong"
                    >
                        <div>
                            <dt class="inline text-ink-soft">{{ $t('Cours') }}</dt>
                            {{ ' ' }}
                            <dd class="inline font-medium">{{ evaluation.course.title }}</dd>
                        </div>
                        <div v-if="attempt.room">
                            <dt class="inline text-ink-soft">{{ $t('Salle') }}</dt>
                            {{ ' ' }}
                            <dd class="inline font-medium">
                                {{ $join(attempt.room, attempt.seat && $t('place :n', { n: attempt.seat })) }}
                            </dd>
                        </div>
                        <div v-if="attempt.extra_time_percent > 0">
                            <dt class="sr-only">{{ $t('Aménagement') }}</dt>
                            <dd class="inline font-medium">
                                {{ $t('Temps majoré de :n %', { n: attempt.extra_time_percent }) }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <p
                    v-if="evaluation.instructions"
                    dir="auto"
                    class="border-b border-rule-strong px-5 py-4 whitespace-pre-line"
                >
                    {{ evaluation.instructions }}
                </p>

                <ol>
                    <li
                        v-for="question in questions"
                        :id="`q-${question.id}`"
                        :key="question.id"
                        :data-question="question.id"
                        class="scroll-mt-20"
                    >
                        <CopyRow>
                            <template #margin>
                                <div class="pt-6">
                                    <p class="hand text-xl text-pen-blue">{{ question.position }}</p>
                                    <p class="text-xs text-ink-soft">
                                        {{ $tn(question.points, ':count pt', ':count pts').replace('.', ',') }}
                                    </p>
                                    <button
                                        type="button"
                                        class="mt-2 inline-flex size-8 items-center justify-center rounded-sm hover:bg-tint"
                                        :aria-pressed="flagged.has(question.id)"
                                        :aria-label="$t('Marquer la question :n à revoir', { n: question.position })"
                                        @click="toggleFlag(question.id)"
                                    >
                                        <Flag
                                            class="size-4"
                                            :class="flagged.has(question.id) ? 'fill-marker text-ink' : 'text-ink-soft'"
                                        />
                                    </button>
                                </div>
                            </template>
                            <div class="border-b py-6">
                                <QuestionInput
                                    :question="question"
                                    :model-value="queue.values.get(question.id) ?? null"
                                    :disabled="isLocked"
                                    :upload="upload"
                                    @update:model-value="queue.setAnswer(question.id, $event)"
                                />
                            </div>
                        </CopyRow>
                    </li>
                </ol>
                <div class="px-5 py-8 text-center">
                    <Button size="lg" :disabled="isLocked" @click="isConfirming = true">{{
                        $t('Remettre la copie')
                    }}</Button>
                </div>
            </main>

            <aside class="max-lg:hidden">
                <div class="sticky top-24 border border-rule-strong bg-paper p-4">
                    <p class="mb-3 font-bold">
                        {{ $t(':done sur :total', { done: answered.size, total: questions.length }) }}
                    </p>
                    <QuestionNav
                        :questions="questions"
                        :answered="answered"
                        :flagged="flagged"
                        :current="current"
                        @go="go"
                    />
                    <template v-if="messages.length">
                        <p class="mt-5 mb-1 border-t pt-4 font-bold">{{ $t('Annonces de la salle') }}</p>
                        <ul class="space-y-2 text-sm">
                            <li v-for="message in messages" :key="message.id">
                                <span class="text-ink-soft tabular">{{ formatTime(message.created_at) }}</span>
                                {{ message.body }}
                            </li>
                        </ul>
                    </template>
                </div>
            </aside>
        </div>

        <!-- Annonces et avertissements, au-dessus de la copie -->
        <div class="fixed inset-x-0 bottom-0 z-30 mx-auto grid max-w-2xl gap-2 p-4" aria-live="assertive">
            <div
                v-if="queue.isSessionExpired.value"
                class="flex items-start gap-3 border-2 border-pen-red bg-paper p-4"
            >
                <TriangleAlert class="mt-0.5 size-5 shrink-0 text-pen-red" aria-hidden="true" />
                <p>
                    {{
                        $t(
                            'Votre session a expiré. Vos réponses sont gardées sur cet appareil : reconnectez-vous dans un nouvel onglet, puis revenez ici.',
                        )
                    }}
                </p>
            </div>
            <div v-if="warning" class="flex items-start gap-3 border-2 border-pen-red bg-paper p-4">
                <TriangleAlert class="mt-0.5 size-5 shrink-0 text-pen-red" aria-hidden="true" />
                <p class="flex-1">{{ $t(warning) }}</p>
                <button type="button" :aria-label="$t('Fermer')" @click="warning = null"><X class="size-5" /></button>
            </div>
            <div v-for="message in openMessages" :key="message.id" class="flex items-start gap-3 bg-marker p-4">
                <Megaphone class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                <p class="flex-1"><strong>{{ $t('Le surveillant') }}</strong> {{ message.body }}</p>
                <button type="button" :aria-label="$t('Fermer')" @click="dismissed.add(message.id)">
                    <X class="size-5" />
                </button>
            </div>
        </div>

        <!-- Mode sécurisé : la copie reste couverte tant que le plein écran n'est pas rétabli. Le temps continue. -->
        <div
            v-if="evaluation.secure_mode && !isFullscreen && !isLocked"
            class="fixed inset-0 z-40 flex items-center justify-center bg-paper/95 p-4"
            role="alertdialog"
            aria-labelledby="fullscreen-title"
        >
            <div class="max-w-md border border-rule-strong bg-paper p-8 text-center">
                <h2 id="fullscreen-title" class="text-xl font-bold">{{ $t("L'épreuve se passe en plein écran") }}</h2>
                <p class="mt-2">
                    {{
                        $t(
                            'Vos réponses sont enregistrées et le temps continue. Revenez en plein écran pour poursuivre.',
                        )
                    }}
                </p>
                <p v-if="remaining !== null" class="mt-3 font-mono text-2xl font-semibold tabular" dir="ltr">
                    {{ formatClock(remaining) }}
                </p>
                <Button v-focus size="lg" class="mt-5" @click="enterFullscreen">{{
                    $t('Passer en plein écran')
                }}</Button>
            </div>
        </div>

        <div
            v-if="isSubmitting"
            class="fixed inset-0 z-50 flex items-center justify-center bg-paper/95 p-4"
            role="alertdialog"
            aria-labelledby="submitting-title"
        >
            <div class="max-w-md border border-rule-strong bg-paper p-8 text-center">
                <h2 id="submitting-title" class="text-xl font-bold">
                    {{ isOver ? $t('Le temps est écoulé') : $t('Remise de la copie') }}
                </h2>
                <p class="mt-2">
                    {{
                        queue.isOnline.value
                            ? $t('Envoi de vos dernières réponses…')
                            : $t('Le réseau est coupé. Laissez cette page ouverte : la copie partira dès son retour.')
                    }}
                </p>
                <SaveStatus
                    v-if="!queue.isOnline.value"
                    class="mt-3 justify-center"
                    :is-online="false"
                    :pending="queue.pendingCount.value"
                    :saved-at="null"
                    :offline-for="offlineFor"
                />
            </div>
        </div>

        <Dialog v-model:open="isConfirming">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ $t('Remettre votre copie ?') }}</DialogTitle>
                    <DialogDescription>
                        {{
                            empty.length === 0
                                ? $t('Toutes les questions ont une réponse.')
                                : $tn(empty.length, ':count question est vide :', ':count questions sont vides :')
                        }}
                    </DialogDescription>
                </DialogHeader>
                <QuestionNav
                    v-if="empty.length"
                    :questions="empty"
                    :answered="answered"
                    :flagged="flagged"
                    :current="null"
                    @go="((isConfirming = false), go($event))"
                />
                <p>{{ $t('Une copie remise ne peut plus être modifiée.') }}</p>
                <DialogFooter>
                    <Button variant="ghost" @click="isConfirming = false">{{ $t('Continuer à composer') }}</Button>
                    <Button @click="((isConfirming = false), submit())">{{ $t('Remettre la copie') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Toaster position="top-center" />
    </div>
</template>
