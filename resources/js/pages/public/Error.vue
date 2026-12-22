<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { home } from '@/routes';

const props = defineProps<{ status: number }>();
const texts: Record<number, [string, string]> = {
    403: ["Cette page n'est pas pour votre compte", 'Votre rôle ne donne pas accès à cet espace.'],
    404: ['Page introuvable', "L'adresse est fausse, ou le contenu n'est plus accessible."],
    429: ['Trop de demandes', 'Attendez une minute, puis réessayez.'],
    503: ['EduFlow est en maintenance', 'Revenez dans quelques minutes.'],
};
const text = computed(() => texts[props.status] ?? texts[404]);
const user = computed(() => usePage().props.auth?.user);
</script>

<template>
    <Head :title="t(text[0])" />
    <div class="flex min-h-[70svh] items-center justify-center seyes px-4">
        <div class="max-w-md border border-rule-strong bg-paper p-8">
            <p class="hand text-3xl text-pen-red" dir="ltr">{{ status }}</p>
            <h1 class="mt-3 text-2xl font-bold">{{ $t(text[0]) }}</h1>
            <p class="mt-2 text-ink-soft">{{ $t(text[1]) }}</p>
            <Button class="mt-6" as-child
                ><Link :href="user?.home ?? home()">{{
                    user ? $t('Retour à mon espace') : $t("Retour à l'accueil")
                }}</Link></Button
            >
        </div>
    </div>
</template>
