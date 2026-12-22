<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Mail, MessagesSquare } from '@lucide/vue';
import { computed, ref } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import type { AdviceItem } from '@/components/learn/Advice.vue';
import Advice from '@/components/learn/Advice.vue';
import CourseOutlineNav from '@/components/learn/CourseOutlineNav.vue';
import EvaluationRow from '@/components/learn/EvaluationRow.vue';
import KeepOffline from '@/components/learn/KeepOffline.vue';
import LiveRow from '@/components/learn/LiveRow.vue';
import type { RewardsData } from '@/components/learn/Rewards.vue';
import Rewards from '@/components/learn/Rewards.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Progress } from '@/components/ui/progress';
import { formatDate, formatScore } from '@/lib/format';
import type { LiveSummary } from '@/live/types';
import forum from '@/routes/forum';
import learn from '@/routes/learn';
import messages from '@/routes/messages';
import type { CourseCard, LearnerEvaluation, OutlineModule } from '@/types';

const props = defineProps<{
    course: CourseCard;
    enrollment: {
        percent: number;
        group: string | null;
        trainer: string | null;
        trainer_id: number;
        ends_at: string | null;
    };
    modules: OutlineModule[];
    next: { key: string; title: string } | null;
    evaluations: LearnerEvaluation[];
    live: LiveSummary[];
    grading: { label: string; weight: number }[];
    pass_mark: number;
    advice: AdviceItem[];
    rewards: RewardsData | null;
}>();
const totalWeight = computed(() => props.grading.reduce((sum, component) => sum + Number(component.weight), 0));
const isLeaving = ref(false);
</script>

<template>
    <Head :title="course.title" />
    <header class="mb-10 grid grid-cols-1 items-center gap-x-8 gap-y-5 sm:grid-cols-[8.5rem_minmax(0,1fr)]">
        <CourseCover :title="course.title" :code="course.code" :cover="course.cover" class="max-w-34" />
        <div>
            <h1 class="text-3xl leading-tight font-bold tracking-tight">{{ course.title }}</h1>
            <p class="mt-1 text-ink-soft">
                {{ $join(enrollment.trainer ?? course.owner, enrollment.group) }}
                <template v-if="enrollment.ends_at"
                    >. {{ $t("Accès jusqu'au :date", { date: formatDate(enrollment.ends_at) }) }}</template
                >
            </p>
            <div class="mt-4 flex max-w-md items-center gap-3">
                <Progress :value="enrollment.percent" :tone="enrollment.percent === 100 ? 'green' : 'blue'" />
                <span class="shrink-0 text-sm text-ink-soft tabular">{{ enrollment.percent }} %</span>
            </div>
            <div class="mt-5 flex flex-wrap gap-2">
                <Button v-if="next" as-child>
                    <Link :href="learn.lessons.show({ course: course.slug, key: next.key })">{{
                        $t('Continuer : :lesson', { lesson: next.title })
                    }}</Link>
                </Button>
                <Button variant="outline" as-child
                    ><Link :href="forum.index(course.slug)"><MessagesSquare />{{ $t('Forum') }}</Link></Button
                >
                <Button variant="outline" as-child
                    ><Link :href="messages.index({ query: { to: enrollment.trainer_id } })"
                        ><Mail />{{ $t('Écrire au formateur') }}</Link
                    ></Button
                >
                <KeepOffline :course="course.slug" :modules="modules" />
            </div>
        </div>
    </header>

    <div class="grid grid-cols-1 gap-x-14 gap-y-12 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <section>
            <SectionTitle :title="$t('Leçons')" />
            <div class="border-t border-rule-strong"><CourseOutlineNav :slug="course.slug" :modules="modules" /></div>
        </section>
        <div class="space-y-12">
            <section v-if="live.length">
                <SectionTitle :title="$t('Classes en direct')" />
                <ul class="border-t border-rule-strong">
                    <LiveRow v-for="item in live" :key="item.id" :session="item" />
                </ul>
            </section>
            <section v-if="advice.length">
                <SectionTitle :title="$t('À revoir')" :description="$t('D\'après vos dernières copies corrigées.')" />
                <Advice :items="advice" :course="course.slug" />
            </section>
            <section v-if="evaluations.length">
                <SectionTitle :title="$t('Évaluations')" />
                <ul class="border-t border-rule-strong">
                    <EvaluationRow v-for="evaluation in evaluations" :key="evaluation.id" :evaluation="evaluation" />
                </ul>
            </section>
            <section v-if="rewards">
                <SectionTitle :title="$t('Points et badges')" />
                <Rewards :rewards="rewards" />
            </section>
            <section v-if="grading.length">
                <SectionTitle :title="$t('Note finale')" />
                <dl class="border-t border-rule-strong">
                    <div
                        v-for="component in grading"
                        :key="component.label"
                        class="flex justify-between gap-4 border-b py-2.5"
                    >
                        <dt>{{ component.label }}</dt>
                        <dd class="font-medium tabular">
                            {{ Math.round((Number(component.weight) / totalWeight) * 100) }} %
                        </dd>
                    </div>
                </dl>
                <p class="mt-3 text-sm text-ink-soft">
                    {{
                        $t('Certificat délivré à partir de :mark/20, une fois toutes les leçons terminées.', {
                            mark: formatScore(pass_mark),
                        })
                    }}
                </p>
            </section>
            <Dialog v-model:open="isLeaving">
                <DialogTrigger class="text-sm text-ink-soft underline underline-offset-4 hover:text-pen-red">{{
                    $t('Me désinscrire de ce cours')
                }}</DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{{ $t('Quitter « :course » ?', { course: course.title }) }}</DialogTitle>
                        <DialogDescription>{{
                            $t(
                                'Votre place sera proposée à la première personne en attente. Votre progression est gardée si vous revenez.',
                            )
                        }}</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="ghost" @click="isLeaving = false">{{ $t('Rester') }}</Button>
                        <Button
                            variant="destructive"
                            @click="router.delete(learn.enrollments.destroy.url(course.slug))"
                            >{{ $t('Me désinscrire') }}</Button
                        >
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
