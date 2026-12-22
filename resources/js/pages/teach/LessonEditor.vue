<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Trash2 } from '@lucide/vue';
import type { JSONContent } from '@tiptap/vue-3';
import { defineAsyncComponent, ref, watch } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import Field from '@/components/Field.vue';
import RuleBuilder from '@/components/rules/RuleBuilder.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import StreamVideo from '@/components/StreamVideo.vue';
import type { CourseHeader } from '@/components/teach/CourseShell.vue';
import type { MediaSettings } from '@/components/teach/MediaDetails.vue';
import MediaDetails from '@/components/teach/MediaDetails.vue';
import MediaUpload from '@/components/teach/MediaUpload.vue';
import StreamingStatus from '@/components/teach/StreamingStatus.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import { useAutosave } from '@/composables/useAutosave';
import { formatTime } from '@/lib/format';
import { http } from '@/lib/http';
import type { Rule, RuleReferences } from '@/lib/rules';
import teach from '@/routes/teach';
import type { LessonType } from '@/types';

const RichEditor = defineAsyncComponent(() => import('@/components/editor/RichEditor.vue'));
const DocumentViewer = defineAsyncComponent(() => import('@/components/DocumentViewer.vue'));

type Lesson = {
    id: number;
    key: string;
    title: string;
    type: LessonType;
    content: JSONContent | null;
    evaluation_id: number | null;
    duration_min: number;
    is_required: boolean;
    unlock_rule: Rule | null;
    themes: string[] | null;
    module: string;
};
const props = defineProps<{
    course: CourseHeader;
    lesson: Lesson;
    media:
        | (MediaSettings & {
              size: number;
              url: string;
              is_mine: boolean;
              watermark: string[] | null;
              stream: string | null;
              streaming: 'pending' | 'ready' | 'failed' | null;
              percent: number;
              qualities: number[];
          })
        | null;
    library: { id: number; title: string; kind: string }[];
    quizzes: { id: number; title: string }[];
    references: RuleReferences;
    themes: string[];
}>();

const params = { course: props.course.slug, lesson: props.lesson.id };
const { state, savedAt, change, flush } = useAutosave<Lesson & { media_id: number | null }>((changes, keepalive) =>
    http('PUT', teach.lessons.update.url(params), changes, { keepalive }),
);

const title = ref(props.lesson.title);
const duration = ref(props.lesson.duration_min);
const required = ref(props.lesson.is_required);
const quiz = ref<number | null>(props.lesson.evaluation_id);
const rule = ref<Rule | null>(props.lesson.unlock_rule);
const themes = ref<string[]>(props.lesson.themes ?? []);
watch(title, (value) => value.trim() && change({ title: value }));
watch(duration, (value) => value > 0 && change({ duration_min: value }));
watch(required, (value) => change({ is_required: value }, 100));
watch(quiz, (value) => change({ evaluation_id: value }, 100));
watch(rule, (value) => change({ unlock_rule: value }));
watch(themes, (value) => change({ themes: value }, 300), { deep: true });

// Une leçon ne dépend pas d'elle-même.
const references = {
    ...props.references,
    lessons: props.references.lessons.filter((item) => item.key !== props.lesson.key),
};

async function useMedia(id: number | null) {
    change({ media_id: id }, 0);
    await flush();
    router.reload({ only: ['media', 'library'] });
}
</script>

<template>
    <Head :title="title" />
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <Link
            :href="teach.content.show(course.slug)"
            class="inline-flex items-center gap-1.5 text-sm text-ink-soft hover:text-pen-blue"
            ><ArrowLeft class="size-4 rtl:rotate-180" aria-hidden="true" />{{
                $join(course.title, lesson.module)
            }}</Link
        >
        <p class="text-sm" role="status" :class="state === 'error' ? 'text-pen-red' : 'text-ink-soft'">
            {{
                state === 'error'
                    ? $t('Pas encore enregistré, nouvel essai dans 5 secondes')
                    : state === 'pending' || state === 'saving'
                      ? $t('Enregistrement…')
                      : savedAt
                        ? $t('Enregistré à :time', { time: formatTime(savedAt) })
                        : $t('Enregistrement automatique')
            }}
        </p>
    </div>

    <input
        v-model="title"
        class="w-full border-b border-transparent bg-transparent text-3xl leading-tight font-bold tracking-tight outline-none placeholder:text-ink-soft hover:border-[var(--rule-strong)] focus:border-[var(--blue)]"
        maxlength="150"
        :aria-label="$t('Titre de la leçon')"
        :placeholder="$t('Titre de la leçon')"
    />

    <div class="mt-8 grid grid-cols-1 gap-x-12 gap-y-12 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <div class="min-w-0 space-y-10">
            <section v-if="lesson.type === 'video' || lesson.type === 'document'">
                <template v-if="media">
                    <template v-if="media.kind === 'video'">
                        <StreamVideo :key="`${media.id}-${media.streaming}`" :url="media.url" :stream="media.stream" />
                        <StreamingStatus :key="media.id" :media="media" @ready="router.reload({ only: ['media'] })" />
                    </template>
                    <DocumentViewer
                        v-else
                        :key="`${media.id}-${media.is_protected}`"
                        :url="media.url"
                        :title="media.title"
                        :watermark="media.watermark"
                    />
                    <button
                        type="button"
                        class="mt-2 text-sm text-pen-blue underline underline-offset-4"
                        @click="useMedia(null)"
                    >
                        {{ $t('Choisir un autre fichier') }}
                    </button>
                    <MediaDetails v-if="media.is_mine" :key="media.id" :media="media" class="mt-6" />
                    <p v-else class="mt-4 text-sm text-ink-soft">
                        {{ $t('Ressource partagée par un collègue : lui seul en change le titre et les droits.') }}
                    </p>
                </template>
                <template v-else>
                    <MediaUpload :kind="lesson.type" @uploaded="useMedia($event.id)" />
                    <Field
                        v-if="library.some((item) => item.kind === lesson.type)"
                        class="mt-4 max-w-md"
                        :label="$t('Ou reprendre un fichier déjà envoyé')"
                        for="library"
                    >
                        <NativeSelect id="library" :model-value="''" @update:model-value="useMedia(Number($event))">
                            <option value="" disabled>{{ $t('Choisir') }}</option>
                            <option
                                v-for="item in library.filter((entry) => entry.kind === lesson.type)"
                                :key="item.id"
                                :value="item.id"
                            >
                                {{ item.title }}
                            </option>
                        </NativeSelect>
                    </Field>
                </template>
            </section>

            <Field
                v-if="lesson.type === 'quiz'"
                :label="$t('Quiz de cette leçon')"
                for="quiz"
                :hint="
                    $t(
                        'Le quiz se prépare dans l\'onglet Évaluations. La leçon est terminée quand l\'apprenant atteint le seuil.',
                    )
                "
            >
                <NativeSelect id="quiz" v-model="quiz" class="max-w-md">
                    <option :value="null">{{ $t('Choisir un quiz') }}</option>
                    <option v-for="item in quizzes" :key="item.id" :value="item.id">{{ item.title }}</option>
                </NativeSelect>
                <Link
                    :href="teach.evaluations.create(course.slug, { query: { kind: 'quiz' } })"
                    class="text-sm text-pen-blue underline underline-offset-4"
                    >{{ $t('Préparer un nouveau quiz') }}</Link
                >
            </Field>

            <section>
                <SectionTitle v-if="lesson.type !== 'text'" :title="$t('Texte d\'accompagnement')" />
                <RichEditor :content="lesson.content" @change="change({ content: $event })" />
            </section>

            <section>
                <SectionTitle
                    :title="$t('Conditions d\'accès')"
                    :description="
                        $t(
                            'La leçon reste verrouillée tant qu\'elles ne sont pas remplies. L\'apprenant voit ce qu\'il lui manque.',
                        )
                    "
                />
                <RuleBuilder v-model="rule" :references="references" />
            </section>
        </div>

        <aside class="space-y-6 lg:sticky lg:top-6 lg:self-start">
            <Field :label="$t('Durée estimée (minutes)')" for="duration"
                ><Input id="duration" v-model.number="duration" type="number" min="1" max="600" class="w-28"
            /></Field>
            <label class="flex items-start justify-between gap-4">
                <span
                    ><span class="block text-sm font-medium">{{ $t('Obligatoire') }}</span
                    ><span class="text-sm text-ink-soft">{{
                        $t('Compte dans la progression et le certificat.')
                    }}</span></span
                >
                <Switch v-model="required" class="mt-0.5" />
            </label>
            <fieldset v-if="props.themes.length && lesson.type !== 'quiz'">
                <legend class="text-sm font-medium">{{ $t('Thèmes expliqués') }}</legend>
                <p class="mt-0.5 mb-2 text-sm text-ink-soft">
                    {{ $t('Un apprenant qui rate des questions sur ces thèmes est renvoyé vers cette leçon.') }}
                </p>
                <label v-for="theme in props.themes" :key="theme" class="flex items-center gap-2.5 py-1">
                    <Checkbox
                        :model-value="themes.includes(theme)"
                        @update:model-value="
                            (value) => (themes = value ? [...themes, theme] : themes.filter((item) => item !== theme))
                        "
                    />{{ theme }}
                </label>
            </fieldset>
            <ConfirmButton
                :title="$t('Supprimer cette leçon ?')"
                :description="$t('Elle disparaît du brouillon. La version publiée n\'est pas touchée.')"
                :action="$t('Supprimer la leçon')"
                variant="ghost"
                @confirm="router.delete(teach.lessons.destroy.url(params))"
            >
                <Trash2 class="text-pen-red" />{{ $t('Supprimer la leçon') }}
            </ConfirmButton>
        </aside>
    </div>
</template>
