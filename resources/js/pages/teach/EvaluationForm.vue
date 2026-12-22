<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Dices, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import CopyRow from '@/components/CopyRow.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuestionReview from '@/components/questions/QuestionReview.vue';
import RuleBuilder from '@/components/rules/RuleBuilder.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import type { CourseHeader } from '@/components/teach/CourseShell.vue';
import ScoreInput from '@/components/ScoreInput.vue';
import { displayFormats } from '@/lib/displayFormats';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatNumber, toLocalInput } from '@/lib/format';
import { http } from '@/lib/http';
import { t } from '@/lib/i18n';
import type { Rule, RuleReferences } from '@/lib/rules';
import teach from '@/routes/teach';
import type { Question } from '@/types';

type DrawRule = { bank_id: number; theme: string | null; difficulty: number | null; count: number };
type Bank = {
    id: number;
    title: string;
    stock: { theme: string; difficulty: number; total: number; points: number }[];
};
const props = defineProps<{
    course: CourseHeader;
    evaluation: {
        id: number | null;
        title: string;
        kind: 'quiz' | 'assignment' | 'exam';
        instructions: string | null;
        status: 'draft' | 'ready';
        opens_at: string | null;
        closes_at: string | null;
        duration_min: number | null;
        draw_rules: DrawRule[];
        access_rule: Rule | null;
        shuffle_questions: boolean;
        shuffle_options: boolean;
        secure_mode: boolean;
        max_attempts: number | null;
        pass_score: number;
        double_marking: boolean;
        marking_gap: number;
        is_locked: boolean;
    };
    banks: Bank[];
    references: RuleReferences;
}>();

const isExam = computed(() => props.evaluation.kind === 'exam');
const { id, is_locked: isLocked, opens_at: opensAt, closes_at: closesAt, ...fields } = props.evaluation;
const form = useForm({ ...fields, opens_at: toLocalInput(opensAt), closes_at: toLocalInput(closesAt) });

const bankOf = (rule: DrawRule) => props.banks.find((bank) => bank.id === rule.bank_id);
const themes = (rule: DrawRule) => [...new Set(bankOf(rule)?.stock.map((item) => item.theme))].sort();
const matching = (rule: DrawRule) =>
    bankOf(rule)?.stock.filter(
        (item) =>
            (!rule.theme || item.theme === rule.theme) && (!rule.difficulty || item.difficulty === rule.difficulty),
    ) ?? [];
const available = (rule: DrawRule) => matching(rule).reduce((sum, item) => sum + item.total, 0);
/** Points attendus d'un tirage : moyenne des questions possibles. */
const points = (rule: DrawRule) => {
    const stock = matching(rule);
    const total = available(rule);

    return total === 0 ? 0 : (stock.reduce((sum, item) => sum + item.points * item.total, 0) / total) * rule.count;
};
const totalQuestions = computed(() => form.draw_rules.reduce((sum, rule) => sum + (rule.count || 0), 0));
const totalPoints = computed(() => form.draw_rules.reduce((sum, rule) => sum + points(rule), 0));
const addRule = () => form.draw_rules.push({ bank_id: props.banks[0].id, theme: null, difficulty: null, count: 5 });

const submit = () =>
    form
        .transform((data) => ({
            ...data,
            opens_at: data.opens_at ? new Date(data.opens_at).toISOString() : null,
            closes_at: data.closes_at ? new Date(data.closes_at).toISOString() : null,
        }))
        .submit(
            id === null
                ? teach.evaluations.store(props.course.slug)
                : teach.evaluations.update({ course: props.course.slug, evaluation: id }),
            { preserveScroll: true },
        );

const sample = ref<Question[] | null>(null);
const sampleError = ref('');
const draw = async () => {
    sampleError.value = '';

    try {
        sample.value = await http<Question[]>(
            'GET',
            teach.evaluations.preview.url({ course: props.course.slug, evaluation: id! }),
        );
    } catch (error) {
        sampleError.value = (error as Error).message;
    }
};
const titles = { quiz: 'Nouveau quiz', assignment: 'Nouveau devoir', exam: 'Nouvel examen' };
const levels = ['Facile', 'Moyenne', 'Difficile'];
</script>

<template>
    <Head :title="evaluation.title || $t(titles[evaluation.kind])" />
    <PageHeader
        :title="evaluation.title || $t(titles[evaluation.kind])"
        :back="{
            label: $t('Évaluations : :course', { course: course.title }),
            href: teach.evaluations.index(course.slug),
        }"
    >
        <template #actions
            ><Button v-if="id !== null" variant="outline" type="button" @click="draw"
                ><Dices />{{ $t('Tirer un exemple de sujet') }}</Button
            ></template
        >
    </PageHeader>
    <p v-if="isLocked" class="mb-8 bg-tint px-4 py-3">
        {{ $t('Des candidats ont déjà composé : cette évaluation ne se modifie plus.') }}
    </p>
    <p v-if="sampleError" class="mb-6 text-pen-red" role="alert">{{ sampleError }}</p>

    <form class="max-w-4xl" @submit.prevent="submit">
        <fieldset :disabled="isLocked" class="space-y-12">
            <section class="grid gap-6">
                <Field :label="$t('Titre')" for="title" :error="form.errors.title"
                    ><Input id="title" v-model="form.title" required maxlength="150"
                /></Field>
                <Field :label="$t('Consignes')" for="instructions" :error="form.errors.instructions"
                    ><Textarea id="instructions" v-model="form.instructions" maxlength="5000"
                /></Field>
            </section>

            <section>
                <SectionTitle
                    :title="$t('Sujet')"
                    :description="
                        $t(
                            'Chaque candidat reçoit son propre tirage. Le poids d\'une question dans la banque augmente ses chances d\'être tirée.',
                        )
                    "
                />
                <p v-if="banks.length === 0">
                    {{ $t("Vous n'avez pas encore de banque de questions.") }}
                    <Link :href="teach.banks.index()" class="text-pen-blue underline underline-offset-4">{{
                        $t('Créer une banque')
                    }}</Link>
                </p>
                <template v-else>
                    <ul class="border-t border-rule-strong">
                        <li
                            v-for="(rule, index) in form.draw_rules"
                            :key="index"
                            class="flex flex-wrap items-center gap-2 border-b py-3"
                        >
                            <Input
                                v-model.number="rule.count"
                                type="number"
                                min="1"
                                max="100"
                                class="w-18"
                                :aria-label="$t('Nombre de questions')"
                            />
                            <span>{{ $t('questions de') }}</span>
                            <NativeSelect
                                v-model="rule.bank_id"
                                class="w-56"
                                :aria-label="$t('Banque')"
                                @change="rule.theme = null"
                                ><option v-for="bank in banks" :key="bank.id" :value="bank.id">
                                    {{ bank.title }}
                                </option></NativeSelect
                            >
                            <NativeSelect v-model="rule.theme" class="w-44" :aria-label="$t('Thème')"
                                ><option :value="null">{{ $t('Tous les thèmes') }}</option>
                                <option v-for="theme in themes(rule)" :key="theme" :value="theme">
                                    {{ theme }}
                                </option></NativeSelect
                            >
                            <NativeSelect v-model="rule.difficulty" class="w-40" :aria-label="$t('Difficulté')"
                                ><option :value="null">{{ $t('Toute difficulté') }}</option>
                                <option v-for="(level, i) in levels" :key="level" :value="i + 1">
                                    {{ $t(level) }}
                                </option></NativeSelect
                            >
                            <span
                                class="text-sm"
                                :class="available(rule) < rule.count ? 'font-medium text-pen-red' : 'text-ink-soft'"
                                >{{ $t('sur :n', { n: available(rule) }) }}</span
                            >
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                class="ms-auto"
                                :aria-label="$t('Retirer cette ligne')"
                                @click="form.draw_rules.splice(index, 1)"
                                ><X
                            /></Button>
                        </li>
                    </ul>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                        <Button type="button" variant="outline" size="sm" @click="addRule"
                            ><Plus />{{ $t('Ajouter des questions') }}</Button
                        >
                        <p v-if="totalQuestions" class="font-medium">
                            {{
                                $join(
                                    $tn(totalQuestions, ':count question', ':count questions'),
                                    $t('environ :points points, ramenés sur :scale', {
                                        points: formatNumber(totalPoints),
                                        scale: displayFormats().scale,
                                    }),
                                )
                            }}
                        </p>
                    </div>
                    <p v-if="form.errors.draw_rules" class="mt-2 text-sm text-pen-red" role="alert">
                        {{ form.errors.draw_rules }}
                    </p>
                    <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="flex items-center gap-3"
                            ><Switch v-model="form.shuffle_questions" />{{
                                $t("Mélanger l'ordre des questions")
                            }}</label
                        >
                        <label class="flex items-center gap-3"
                            ><Switch v-model="form.shuffle_options" />{{ $t("Mélanger l'ordre des réponses") }}</label
                        >
                    </div>
                </template>
            </section>

            <section>
                <SectionTitle :title="$t('Déroulement')" />
                <div class="grid grid-cols-1 gap-6 sm:grid-cols-3">
                    <Field
                        :label="$t('Durée (minutes)')"
                        for="duration"
                        :hint="isExam ? undefined : $t('Vide : sans limite de temps.')"
                        :error="form.errors.duration_min"
                        ><Input
                            id="duration"
                            :model-value="form.duration_min ?? ''"
                            type="number"
                            min="1"
                            max="600"
                            :required="isExam"
                            @update:model-value="form.duration_min = $event === '' ? null : Number($event)"
                    /></Field>
                    <Field
                        v-if="!isExam"
                        :label="$t('Nombre d\'essais')"
                        for="attempts"
                        :hint="$t('Vide : sans limite.')"
                        :error="form.errors.max_attempts"
                        ><Input
                            id="attempts"
                            :model-value="form.max_attempts ?? ''"
                            type="number"
                            min="1"
                            @update:model-value="form.max_attempts = $event === '' ? null : Number($event)"
                    /></Field>
                    <Field :label="$t('Seuil de réussite')" for="pass" :error="form.errors.pass_score"
                        ><ScoreInput id="pass" v-model="form.pass_score"
                    /></Field>
                    <template v-if="!isExam">
                        <Field :label="$t('Ouverture')" for="opens" :error="form.errors.opens_at"
                            ><Input id="opens" v-model="form.opens_at" type="datetime-local"
                        /></Field>
                        <Field :label="$t('Fermeture')" for="closes" :error="form.errors.closes_at"
                            ><Input id="closes" v-model="form.closes_at" type="datetime-local"
                        /></Field>
                    </template>
                </div>
                <p v-if="isExam" class="mt-4 text-ink-soft">
                    {{
                        opensAt
                            ? $t('Planifié du :start au :end par le responsable pédagogique.', {
                                  start: formatDateTime(opensAt),
                                  end: formatDateTime(closesAt),
                              })
                            : $t(
                                  'Le responsable pédagogique fixera la date, les salles et les surveillants. Une seule tentative est possible.',
                              )
                    }}
                </p>
                <label v-if="isExam" class="mt-5 flex items-start gap-3"
                    ><Switch v-model="form.secure_mode" class="mt-0.5" /><span
                        >{{ $t('Mode sécurisé')
                        }}<span class="block text-sm text-ink-soft">{{
                            $t("Plein écran, et sorties d'onglet, copies et collages signalés au surveillant.")
                        }}</span></span
                    ></label
                >
            </section>

            <section v-if="evaluation.kind !== 'quiz'">
                <SectionTitle :title="$t('Correction')" />
                <label class="flex items-start gap-3"
                    ><Switch v-model="form.double_marking" class="mt-0.5" /><span
                        >{{ $t('Double correction')
                        }}<span class="block text-sm text-ink-soft">{{
                            $t(
                                "Deux correcteurs notent sans voir la note de l'autre. Un troisième tranche si l'écart est trop grand.",
                            )
                        }}</span></span
                    ></label
                >
                <Field
                    v-if="form.double_marking"
                    class="mt-4"
                    :label="$t('Écart maximal avant arbitrage (points par question)')"
                    for="gap"
                    :error="form.errors.marking_gap"
                    ><Input
                        id="gap"
                        v-model.number="form.marking_gap"
                        type="number"
                        min="0.5"
                        max="20"
                        step="0.5"
                        class="w-28"
                /></Field>
            </section>

            <section>
                <SectionTitle :title="$t('Conditions d\'accès')" />
                <RuleBuilder
                    v-model="form.access_rule"
                    :references="{
                        ...references,
                        evaluations: references.evaluations.filter((item) => item.id !== id),
                    }"
                />
                <p v-if="form.errors.access_rule" class="mt-2 text-sm text-pen-red">{{ form.errors.access_rule }}</p>
            </section>
        </fieldset>

        <div v-if="!isLocked" class="mt-12 flex flex-wrap items-center gap-4 border-t pt-6">
            <label class="flex items-center gap-3"
                ><Switch
                    :model-value="form.status === 'ready'"
                    @update:model-value="form.status = $event ? 'ready' : 'draft'"
                />{{
                    form.status === 'ready'
                        ? $t('Prête : visible par les apprenants')
                        : $t('Brouillon : invisible pour les apprenants')
                }}</label
            >
            <Button type="submit" size="lg" class="ms-auto" :disabled="form.processing">{{ $t('Enregistrer') }}</Button>
            <ConfirmButton
                v-if="id !== null"
                :title="$t('Supprimer cette évaluation ?')"
                :action="$t('Supprimer')"
                variant="ghost"
                @confirm="router.delete(teach.evaluations.destroy.url({ course: course.slug, evaluation: id }))"
            />
        </div>
    </form>

    <Dialog :open="sample !== null" @update:open="sample = null">
        <DialogContent class="max-h-[92svh] gap-0 overflow-y-auto p-0 sm:max-w-3xl">
            <DialogHeader class="border-b border-rule-strong p-5">
                <DialogTitle>{{ $t('Exemple de sujet') }}</DialogTitle>
                <DialogDescription>{{
                    $t('Un tirage au hasard, parmi tous ceux que les candidats peuvent recevoir.')
                }}</DialogDescription>
                <Button class="mt-2 justify-self-start" variant="outline" size="sm" @click="draw"
                    ><Dices />{{ $t('Tirer un autre sujet') }}</Button
                >
            </DialogHeader>
            <CopyRow v-for="question in sample" :key="question.id">
                <template #margin
                    ><p class="pt-4 hand text-lg text-pen-blue">{{ question.position }}</p>
                    <p class="text-xs text-ink-soft">
                        {{ $tn(question.points, ':count pt', ':count pts', formatNumber(question.points, 2)) }}
                    </p></template
                >
                <div class="border-b py-4"><QuestionReview :question="question" /></div>
            </CopyRow>
        </DialogContent>
    </Dialog>
</template>
