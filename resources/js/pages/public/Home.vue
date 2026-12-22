<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import CourseTile from '@/components/CourseTile.vue';
import ExamDemo from '@/components/public/ExamDemo.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { index as catalog, show } from '@/routes/catalog';
import { lookup } from '@/routes/certificates';
import type { CourseCard } from '@/types';

defineProps<{ courses: CourseCard[] }>();

// Le parcours d'un apprenant, dans l'ordre où il le vit.
const steps = [
    {
        title: 'Apprendre',
        text: "Chaque leçon s'ouvre quand ses prérequis sont remplis, et la page dit lesquels il manque. Une vidéo reprend à la seconde où elle s'est arrêtée, sur n'importe quel appareil.",
    },
    {
        title: 'Composer',
        text: 'Chaque candidat reçoit son propre tirage de questions. Le temps est compté par le serveur, et le surveillant suit la salle en direct.',
    },
    {
        title: 'Corriger',
        text: "Les copies ouvertes arrivent sans nom, avec un barème détaillé et un second correcteur si besoin. Une note publiée ne change plus qu'avec un motif écrit.",
    },
    {
        title: 'Certifier',
        text: "Le certificat porte une signature et un QR code. N'importe qui peut le vérifier, et un document retouché est refusé.",
    },
];
</script>

<template>
    <Head :title="$t('Cours, examens et certificats')" />

    <section class="border-b seyes">
        <div
            class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-x-12 gap-y-10 px-4 py-12 sm:px-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:py-20"
        >
            <div class="bg-paper p-6 sm:p-8">
                <h1 class="text-[2rem] leading-[1.1] font-extrabold tracking-tight sm:text-5xl">
                    <span class="block">{{ $t('Le réseau tombe.') }}</span> <span class="block">{{
                        $t("L'examen continue.")
                    }}</span>
                </h1>
                <p class="mt-5 text-lg">
                    {{ $t("EduFlow réunit les cours, les examens surveillés et les certificats d'un établissement.") }}
                </p>
                <p class="mt-3 text-ink-soft">
                    {{
                        $t(
                            'Essayez sur cette copie : répondez, coupez le réseau, changez votre réponse, puis rétablissez-le.',
                        )
                    }}
                </p>
                <div class="mt-7 flex flex-wrap gap-3">
                    <Button size="lg" as-child><Link :href="catalog()">{{ $t('Voir le catalogue') }}</Link></Button>
                    <Button size="lg" variant="outline" as-child
                        ><Link :href="lookup()">{{ $t('Vérifier un certificat') }}</Link></Button
                    >
                </div>
            </div>
            <ExamDemo />
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16 sm:px-8">
        <SectionTitle :title="$t('Les cours les plus suivis')">
            <Link :href="catalog()" class="text-pen-blue underline underline-offset-4">{{
                $t('Tout le catalogue')
            }}</Link>
        </SectionTitle>
        <div class="grid grid-cols-2 gap-x-6 gap-y-10 md:grid-cols-4">
            <CourseTile v-for="course in courses" :key="course.slug" :course="course" :href="show(course.slug)" />
        </div>
    </section>

    <section class="border-t">
        <ol class="mx-auto max-w-6xl px-4 py-10 sm:px-8">
            <li
                v-for="step in steps"
                :key="step.title"
                class="grid grid-cols-1 gap-x-8 sm:grid-cols-[11rem_minmax(0,1fr)]"
            >
                <h2 class="border-margin pt-5 hand text-2xl text-pen-blue sm:border-e-2 sm:pe-8 sm:pb-6 sm:text-end">
                    {{ $t(step.title) }}
                </h2>
                <p class="max-w-[60ch] pb-6 text-lg sm:pt-6">{{ $t(step.text) }}</p>
            </li>
        </ol>
    </section>
</template>
