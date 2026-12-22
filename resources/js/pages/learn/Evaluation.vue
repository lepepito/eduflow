<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import RuleStatus from '@/components/RuleStatus.vue';
import { outOf } from '@/lib/displayFormats';
import { Button } from '@/components/ui/button';
import { formatClock, formatDateTime, formatDuration, formatScore } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import exam from '@/routes/exam';
import learn from '@/routes/learn';
import type { LearnerEvaluation, RuleNode } from '@/types';

const props = defineProps<{
    evaluation: LearnerEvaluation & { instructions: string | null; pass_score: number; extra_minutes: number };
    refusal: string | null;
    lock: RuleNode | null;
    server_now: string;
}>();

const isExam = computed(() => props.evaluation.kind === 'exam');
const minutes = computed(() => (props.evaluation.duration_min ?? 0) + props.evaluation.extra_minutes);
const facts = computed(() =>
    [
        props.evaluation.duration_min && {
            label: 'Durée',
            value: formatDuration(minutes.value),
            note:
                props.evaluation.extra_minutes > 0
                    ? t('dont :time de temps additionnel', { time: formatDuration(props.evaluation.extra_minutes) })
                    : null,
        },
        { label: 'Questions', value: String(props.evaluation.questions), note: null },
        props.evaluation.opens_at && {
            label: 'Ouverture',
            value: formatDateTime(props.evaluation.opens_at),
            note: null,
        },
        props.evaluation.closes_at && {
            label: 'Fermeture',
            value: formatDateTime(props.evaluation.closes_at),
            note: null,
        },
        {
            label: 'Essais',
            value:
                props.evaluation.max_attempts === null
                    ? t('Sans limite')
                    : tn(props.evaluation.max_attempts, ':count seul', ':count'),
            note: null,
        },
        { label: 'Seuil de réussite', value: formatScore(props.evaluation.pass_score) + outOf(), note: null },
    ].filter((fact) => !!fact),
);

const rules = computed(() =>
    [
        isExam.value && t("Une fois commencé, le temps ne s'arrête plus, même si vous fermez la page."),
        isExam.value &&
            t("Si le réseau est coupé, continuez : vos réponses restent sur l'appareil et partent dès son retour."),
        props.evaluation.secure_mode &&
            t(
                "L'épreuve se passe en plein écran. Changer d'onglet, quitter le plein écran ou copier du texte est signalé au surveillant.",
            ),
        props.evaluation.secure_mode && t('Fermez vos autres applications avant de commencer.'),
    ].filter((rule) => rule !== false),
);

// Compte à rebours avant l'ouverture, calé sur l'heure du serveur.
const offset = new Date(props.server_now).getTime() - Date.now();
const secondsLeft = ref(0);
const tick = () => {
    secondsLeft.value = props.evaluation.opens_at
        ? Math.ceil((new Date(props.evaluation.opens_at).getTime() - Date.now() - offset) / 1000)
        : 0;

    if (props.evaluation.state === 'upcoming' && secondsLeft.value <= 0) {
        window.clearInterval(timer);
        router.reload();
    }
};
let timer = 0;
onMounted(() => {
    tick();
    timer = window.setInterval(tick, 1000);
});
onUnmounted(() => window.clearInterval(timer));

const form = useForm({});
const accepted = ref(false);

async function start() {
    // Le navigateur n'accorde le plein écran que pendant un clic : on le demande avant de changer de page.
    if (props.evaluation.secure_mode) {
        await document.documentElement.requestFullscreen?.().catch(() => {});
    }

    form.submit(exam.start(props.evaluation.id));
}
</script>

<template>
    <Head :title="evaluation.title" />
    <div class="max-w-3xl">
        <PageHeader
            :title="evaluation.title"
            :back="{ label: evaluation.course.title, href: learn.courses.show(evaluation.course.slug) }"
        />

        <dl class="grid grid-cols-2 border-t border-rule-strong sm:grid-cols-3">
            <div v-for="fact in facts" :key="fact.label" class="border-b py-3 pe-4">
                <dt class="text-sm text-ink-soft">{{ $t(fact.label) }}</dt>
                <dd class="text-lg font-bold">{{ fact.value }}</dd>
                <dd v-if="fact.note" class="text-sm text-pen-blue">{{ fact.note }}</dd>
            </div>
        </dl>

        <p v-if="evaluation.instructions" dir="auto" class="mt-8 text-lg whitespace-pre-line">
            {{ evaluation.instructions }}
        </p>

        <section v-if="lock" class="mt-8 border border-rule-strong p-6">
            <h2 class="font-bold">{{ $t('Pour y accéder, il vous reste à :') }}</h2>
            <RuleStatus :rule="lock" class="mt-2" />
        </section>

        <section v-else-if="evaluation.state === 'upcoming'" class="mt-8 border border-rule-strong p-6 text-center">
            <p>{{ $t("L'épreuve ouvre dans") }}</p>
            <p v-if="secondsLeft < 86400" class="mt-1 font-mono text-4xl font-semibold tabular" dir="ltr">
                {{ formatClock(secondsLeft) }}
            </p>
            <p v-else class="mt-1 text-2xl font-bold">
                {{ $tn(Math.floor(secondsLeft / 86400), ':count jour', ':count jours') }}
            </p>
            <p class="mt-2 text-sm text-ink-soft">{{ $t("Cette page s'ouvrira d'elle-même.") }}</p>
        </section>

        <section v-else-if="['open', 'in_progress'].includes(evaluation.state)" class="mt-8">
            <template v-if="rules.length && evaluation.state === 'open'">
                <h2 class="text-xl font-bold">{{ $t('Avant de commencer') }}</h2>
                <ul class="mt-3 space-y-2">
                    <li v-for="rule in rules" :key="rule" class="border-s-2 border-margin ps-4">{{ rule }}</li>
                </ul>
                <label class="mt-6 flex items-start gap-3">
                    <input v-model="accepted" type="checkbox" class="mt-1 size-4 shrink-0 accent-pen-blue" />
                    {{ $t("J'ai lu ces consignes et je suis prêt à composer.") }}
                </label>
            </template>
            <Button
                size="lg"
                class="mt-6"
                :disabled="form.processing || (rules.length > 0 && !accepted && evaluation.state === 'open')"
                @click="start"
            >
                {{ evaluation.state === 'in_progress' ? $t("Reprendre l'épreuve") : $t("Commencer l'épreuve") }}
            </Button>
        </section>

        <section v-else class="mt-8 border border-rule-strong p-6">
            <p class="text-lg font-bold">
                {{
                    evaluation.state === 'awaiting'
                        ? $t('Votre copie est en cours de correction.')
                        : evaluation.state === 'graded'
                          ? $t('Votre note est publiée.')
                          : (refusal ?? $t("L'épreuve est fermée."))
                }}
            </p>
            <Button v-if="evaluation.last_attempt_id" variant="outline" class="mt-4" as-child>
                <Link :href="learn.attempts.show(evaluation.last_attempt_id)">{{ $t('Voir ma copie') }}</Link>
            </Button>
        </section>
        <p v-if="refusal && ['locked'].includes(evaluation.state) && !lock" class="mt-4 text-pen-red">{{ refusal }}</p>
    </div>
</template>
