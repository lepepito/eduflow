<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import LessonIcon from '@/components/LessonIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { formatDuration, formatMoney } from '@/lib/format';
import { login } from '@/routes';
import { index } from '@/routes/catalog';
import checkout from '@/routes/checkout';
import learn from '@/routes/learn';
import type { CourseCard, LessonType } from '@/types';

const props = defineProps<{
    course: CourseCard & {
        seats_left: number | null;
        program: { title: string; semester: number } | null;
        has_certificate: boolean;
    };
    modules: { title: string; lessons: { title: string; type: LessonType; duration_min: number }[] }[];
    enrollment: { status: 'active' | 'waitlisted' | 'completed'; waitlist_position: number | null } | null;
}>();

const user = computed(() => usePage().props.auth.user);
const lessonCount = computed(() => props.modules.reduce((sum, module) => sum + module.lessons.length, 0));
const isFull = computed(() => props.course.seats_left === 0);
const form = useForm({});

const facts = computed(() => [
    { label: 'Formateur', value: props.course.owner },
    { label: 'Établissement', value: props.course.institution },
    {
        label: 'Cursus',
        value: props.course.program ? `${props.course.program.title}, S${props.course.program.semester}` : null,
    },
    { label: 'Durée', value: formatDuration(props.course.hours * 60) },
    { label: 'Places restantes', value: props.course.seats_left === null ? null : String(props.course.seats_left) },
]);
</script>

<template>
    <Head :title="course.title" />
    <div class="mx-auto max-w-6xl px-4 py-10 sm:px-8">
        <PageHeader
            :title="course.title"
            :description="course.summary ?? undefined"
            :back="{ label: $t('Catalogue'), href: index() }"
        />

        <div class="grid grid-cols-1 gap-x-14 gap-y-10 md:grid-cols-[16rem_minmax(0,1fr)]">
            <aside class="md:sticky md:top-8 md:self-start">
                <CourseCover
                    :title="course.title"
                    :code="course.code"
                    :cover="course.cover"
                    size="lg"
                    class="max-w-52 md:max-w-none"
                />
                <p class="mt-5 text-2xl font-bold">
                    {{ course.price_cents === 0 ? $t('Gratuit') : formatMoney(course.price_cents) }}
                </p>

                <div class="mt-3 grid gap-2">
                    <Button v-if="enrollment && enrollment.status !== 'waitlisted'" size="lg" as-child>
                        <Link :href="learn.courses.show(course.slug)">{{ $t('Ouvrir le cours') }}</Link>
                    </Button>
                    <p v-else-if="enrollment" class="bg-pen-amber-soft px-3 py-2 text-pen-amber">
                        {{
                            $t("En liste d'attente, à la place :n. Vous serez prévenu dès qu'une place se libère.", {
                                n: enrollment.waitlist_position ?? '',
                            })
                        }}
                    </p>
                    <Button v-else-if="!user" size="lg" as-child
                        ><Link :href="login()">{{ $t("Se connecter pour s'inscrire") }}</Link></Button
                    >
                    <template v-else-if="user.roles.includes('learner')">
                        <Button v-if="course.price_cents > 0" size="lg" as-child
                            ><Link :href="checkout.course(course.slug)">{{ $t('Acheter ce cours') }}</Link></Button
                        >
                        <Button
                            v-else
                            size="lg"
                            :disabled="form.processing"
                            @click="form.submit(learn.enrollments.store(course.slug))"
                        >
                            {{ isFull ? $t("Rejoindre la liste d'attente") : $t("S'inscrire") }}
                        </Button>
                    </template>
                </div>

                <dl class="mt-6 text-sm">
                    <template v-for="fact in facts" :key="fact.label">
                        <div v-if="fact.value" class="flex justify-between gap-4 border-t py-2">
                            <dt class="text-ink-soft">{{ $t(fact.label) }}</dt>
                            <dd class="text-end font-medium">{{ fact.value }}</dd>
                        </div>
                    </template>
                </dl>
                <p v-if="course.has_certificate" class="border-t pt-3 text-sm">
                    {{ $t('Donne droit à un certificat vérifiable.') }}
                </p>
            </aside>

            <section>
                <SectionTitle
                    :title="$t('Programme')"
                    :description="$tn(lessonCount, ':count leçon', ':count leçons')"
                />
                <ol class="border-t border-rule-strong">
                    <li v-for="(module, index) in modules" :key="module.title" class="border-b py-5">
                        <h3 class="font-bold">{{ index + 1 }}. {{ module.title }}</h3>
                        <ul class="mt-2">
                            <li
                                v-for="lesson in module.lessons"
                                :key="lesson.title"
                                class="flex items-center gap-3 py-1"
                            >
                                <LessonIcon :type="lesson.type" class="text-ink-soft" />
                                <span class="min-w-0 flex-1">{{ lesson.title }}</span>
                                <span class="text-sm text-ink-soft tabular">{{
                                    formatDuration(lesson.duration_min)
                                }}</span>
                            </li>
                        </ul>
                    </li>
                </ol>
            </section>
        </div>
    </div>
</template>
