<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import LocaleMenu from '@/components/LocaleMenu.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { home } from '@/routes';

/** Une feuille posée sur la réglure, avec sa marge rouge. */
defineProps<{ title?: string; description?: string }>();
</script>

<template>
    <div class="flex min-h-svh flex-col seyes">
        <header class="flex items-center justify-between px-4 py-3 sm:px-8">
            <Link :href="home()" :aria-label="$join('EduFlow', $t('Accueil'))" class="rounded-md bg-paper px-2 py-1"
                ><AppLogo
            /></Link>
            <div class="rounded-md bg-paper"><LocaleMenu /><ThemeToggle /></div>
        </header>
        <main class="flex flex-1 items-start justify-center px-4 py-8 sm:items-center">
            <div class="w-full max-w-lg border border-rule-strong bg-paper">
                <div class="ms-6 border-s-2 border-margin py-9 ps-6 pe-6 sm:ms-12 sm:ps-8 sm:pe-10">
                    <h1 class="text-2xl leading-tight font-bold">{{ title ? $t(title) : '' }}</h1>
                    <p v-if="description" class="mt-1.5 text-ink-soft">{{ $t(description) }}</p>
                    <div class="mt-7"><slot /></div>
                </div>
            </div>
        </main>
    </div>
</template>
