<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, Lock } from '@lucide/vue';
import type { JSONContent } from '@tiptap/vue-3';
import { computed, defineAsyncComponent, onMounted, onUnmounted, ref } from 'vue';
import CourseOutlineNav from '@/components/learn/CourseOutlineNav.vue';
import type { LessonMedia } from '@/components/learn/VideoPlayer.vue';
import RuleStatus from '@/components/RuleStatus.vue';
import ScoreMark from '@/components/ScoreMark.vue';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { formatDateTime, formatDuration, formatScore } from '@/lib/format';
import { http } from '@/lib/http';
import { LICENSES } from '@/lib/licenses';
import exam from '@/routes/exam';
import learn from '@/routes/learn';
import type { CourseCard, LearnerEvaluation, LessonType, OutlineModule, RuleNode } from '@/types';

const RichText = defineAsyncComponent(() => import('@/components/editor/RichText.vue'));
const VideoPlayer = defineAsyncComponent(() => import('@/components/learn/VideoPlayer.vue'));
const DocumentViewer = defineAsyncComponent(() => import('@/components/DocumentViewer.vue'));

const props = defineProps<{
    course: CourseCard;
    modules: OutlineModule[];
    percent: number;
    lesson: {
        key: string;
        title: string;
        type: LessonType;
        duration_min: number;
        module: string;
        completed: boolean;
        unlocked: boolean;
        lock: RuleNode | null;
        content: JSONContent | null;
        video_position_s: number;
    };
    media: LessonMedia | null;
    quiz:
        | (LearnerEvaluation & {
              pass_score: number;
              history: {
                  id: number;
                  number: number;
                  score: number | null;
                  status: string;
                  submitted_at: string | null;
              }[];
          })
        | null;
    previous: { key: string; title: string } | null;
    next: { key: string; title: string } | null;
}>();

const url = (key: string) => learn.lessons.show({ course: props.course.slug, key });
const params = { course: props.course.slug, key: props.lesson.key };
const activityUrl = learn.lessons.activity.url(params);
const isDone = ref(props.lesson.completed);

const complete = () =>
    router.post(
        learn.lessons.complete.url(params),
        {},
        { preserveScroll: true, onSuccess: () => (isDone.value = true) },
    );
const videoCompleted = () => {
    if (!isDone.value) {
        isDone.value = true;
        // Le sommaire se met à jour : la leçon suivante vient peut-être de s'ouvrir.
        router.reload({ only: ['modules', 'percent'] });
    }
};
const startQuiz = () => router.post(exam.start.url(props.quiz!.id));
const bestScore = computed(() => props.quiz?.score ?? null);

// Temps de lecture d'une leçon écrite, compté seulement quand la page est visible.
let timer = 0;
onMounted(() => {
    if (props.lesson.unlocked && props.lesson.type !== 'video') {
        timer = window.setInterval(() => {
            if (!document.hidden) {
                http('POST', activityUrl, { seconds: 30 }).catch(() => {});
            }
        }, 30_000);
    }
});
onUnmounted(() => window.clearInterval(timer));
</script>

<template>
    <Head :title="lesson.title" />
    <Link
        :href="learn.courses.show(course.slug)"
        class="mb-4 inline-flex items-center gap-1.5 text-sm text-ink-soft hover:text-pen-blue"
    >
        <ArrowLeft class="size-4 rtl:rotate-180" aria-hidden="true" />{{ course.title }}
    </Link>

    <div class="grid grid-cols-1 gap-x-12 gap-y-12 lg:grid-cols-[minmax(0,1fr)_17rem]">
        <article class="min-w-0">
            <p class="text-ink-soft">{{ lesson.module }}</p>
            <h1 class="mt-1 text-3xl leading-tight font-bold tracking-tight">{{ lesson.title }}</h1>

            <div v-if="!lesson.unlocked && lesson.lock" class="mt-8 border border-rule-strong p-6">
                <p class="flex items-center gap-2 text-lg font-bold">
                    <Lock class="size-5" aria-hidden="true" />{{ $t("Leçon verrouillée. Pour l'ouvrir :") }}
                </p>
                <RuleStatus :rule="lesson.lock" class="mt-3" />
            </div>

            <template v-else>
                <div v-if="lesson.type === 'video' && media" class="mt-6">
                    <VideoPlayer
                        :key="media.id"
                        :media="media"
                        :start-at="lesson.video_position_s"
                        :activity-url="activityUrl"
                        @completed="videoCompleted"
                    />
                </div>
                <DocumentViewer
                    v-else-if="lesson.type === 'document' && media"
                    :key="media.id"
                    class="mt-6"
                    :url="media.url"
                    :title="media.title"
                    :watermark="media.watermark"
                    :download="media.download"
                />
                <p v-if="media && media.license !== 'own'" class="mt-2 text-sm text-ink-soft">
                    {{ $t('Crédit : :credit', { credit: $join(media.credit, $t(LICENSES[media.license])) }) }}
                </p>

                <section v-if="quiz" class="mt-8 border border-rule-strong p-6">
                    <p>
                        {{
                            $join(
                                $tn(quiz.questions, ':count question', ':count questions'),
                                quiz.duration_min && formatDuration(quiz.duration_min),
                            )
                        }}.
                        {{ $t('Il faut :score/20 pour valider cette leçon.', { score: formatScore(quiz.pass_score) }) }}
                    </p>
                    <p v-if="bestScore !== null" class="mt-3 flex items-baseline gap-3">
                        {{ $t('Votre meilleure note') }}
                        <ScoreMark :value="bestScore" :pass="quiz.pass_score" size="lg" />
                    </p>
                    <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-2">
                        <Button v-if="['open', 'in_progress'].includes(quiz.state)" size="lg" @click="startQuiz">
                            {{
                                quiz.state === 'in_progress'
                                    ? $t('Reprendre le quiz')
                                    : quiz.attempts > 0
                                      ? $t('Refaire le quiz')
                                      : $t('Commencer le quiz')
                            }}
                        </Button>
                        <span v-if="quiz.max_attempts" class="text-sm text-ink-soft">{{
                            $t(':done essai(s) sur :max', { done: quiz.attempts, max: quiz.max_attempts })
                        }}</span>
                    </div>
                    <ul v-if="quiz.history.length" class="mt-6 border-t">
                        <li
                            v-for="attempt in quiz.history"
                            :key="attempt.id"
                            class="flex items-center justify-between gap-4 border-b py-2 last:border-b-0"
                        >
                            <span
                                >{{ $t('Essai :n', { n: attempt.number })
                                }}<span v-if="attempt.submitted_at" class="ms-3 text-ink-soft">{{
                                    formatDateTime(attempt.submitted_at)
                                }}</span></span
                            >
                            <Link
                                v-if="attempt.status === 'graded'"
                                :href="learn.attempts.show(attempt.id)"
                                class="flex items-baseline gap-4"
                            >
                                <ScoreMark :value="attempt.score" :pass="quiz.pass_score" /><span
                                    class="text-sm text-pen-blue underline underline-offset-4"
                                    >{{ $t('Voir le corrigé') }}</span
                                >
                            </Link>
                        </li>
                    </ul>
                </section>

                <RichText v-if="lesson.content" :key="lesson.key" :content="lesson.content" class="mt-8" />
            </template>

            <footer class="mt-14 border-t pt-6">
                <div v-if="lesson.unlocked && lesson.type !== 'quiz'" class="mb-8">
                    <p v-if="isDone" class="flex items-center gap-2 font-bold text-pen-green" role="status">
                        <Check class="size-5 stroke-3" aria-hidden="true" />{{ $t('Leçon terminée') }}
                    </p>
                    <Button v-else size="lg" variant="outline" @click="complete"
                        ><Check />{{ $t('Marquer comme terminée') }}</Button
                    >
                </div>
                <nav class="flex flex-wrap justify-between gap-4" :aria-label="$t('Leçons voisines')">
                    <Link v-if="previous" :href="url(previous.key)" class="group flex items-center gap-3">
                        <ArrowLeft class="size-5 text-ink-soft rtl:rotate-180" aria-hidden="true" />
                        <span
                            ><span class="block text-sm text-ink-soft">{{ $t('Leçon précédente') }}</span
                            ><span class="font-medium group-hover:text-pen-blue">{{ previous.title }}</span></span
                        >
                    </Link>
                    <Link v-if="next" :href="url(next.key)" class="group ms-auto flex items-center gap-3 text-end">
                        <span
                            ><span class="block text-sm text-ink-soft">{{ $t('Leçon suivante') }}</span
                            ><span class="font-medium group-hover:text-pen-blue">{{ next.title }}</span></span
                        >
                        <ArrowRight class="size-5 text-ink-soft rtl:rotate-180" aria-hidden="true" />
                    </Link>
                </nav>
            </footer>
        </article>

        <aside class="lg:sticky lg:top-6 lg:max-h-[calc(100svh-3rem)] lg:self-start lg:overflow-y-auto lg:pe-2">
            <div class="mb-5 flex items-center gap-3">
                <Progress :value="percent" /><span class="shrink-0 text-sm text-ink-soft tabular">{{ percent }} %</span>
            </div>
            <nav :aria-label="$t('Sommaire du cours')">
                <CourseOutlineNav :slug="course.slug" :modules="modules" :current="lesson.key" compact />
            </nav>
        </aside>
    </div>
</template>
