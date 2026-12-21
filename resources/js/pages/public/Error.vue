<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { home } from '@/routes';

const props = defineProps<{ status: number }>();
const texts: Record<number, [string, string]> = {
    403: ['Cette page n\'est pas pour votre compte', 'Votre rôle ne donne pas accès à cet espace.'],
    404: ['Page introuvable', 'L\'adresse est fausse, ou le contenu n\'est plus accessible.'],
    429: ['Trop de demandes', 'Attendez une minute, puis réessayez.'],
    503: ['EduFlow est en maintenance', 'Revenez dans quelques minutes.'],
};
const text = computed(() => texts[props.status] ?? texts[404]);
const user = computed(() => usePage().props.auth?.user);
</script>

<template>
    <Head :title="t(text[0])" />
    <div class="seyes flex min-h-[70svh] items-center justify-center px-4">
        <div class="bg-paper border-rule-strong max-w-md border p-8">
            <p class="hand text-pen-red text-3xl" dir="ltr">{{ status }}</p>
            <h1 class="mt-3 text-2xl font-bold">{{ $t(text[0]) }}</h1>
            <p class="text-ink-soft mt-2">{{ $t(text[1]) }}</p>
            <Button class="mt-6" as-child><Link :href="user?.home ?? home()">{{ user ? $t('Retour à mon espace') : $t('Retour à l\'accueil') }}</Link></Button>
        </div>
    </div>
</template>
