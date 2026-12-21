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
    <div class="seyes flex min-h-svh flex-col">
        <header class="flex items-center justify-between px-4 py-3 sm:px-8">
            <Link :href="home()" :aria-label="$t('Accueil')" class="bg-paper rounded-md px-2 py-1"><AppLogo /></Link>
            <div class="bg-paper rounded-md"><LocaleMenu /><ThemeToggle /></div>
        </header>
        <main class="flex flex-1 items-start justify-center px-4 py-8 sm:items-center">
            <div class="bg-paper border-rule-strong w-full max-w-lg border">
                <div class="border-margin ms-6 border-s-2 py-9 ps-6 pe-6 sm:ms-12 sm:ps-8 sm:pe-10">
                    <h1 class="text-2xl leading-tight font-bold">{{ title ? $t(title) : '' }}</h1>
                    <p v-if="description" class="text-ink-soft mt-1.5">{{ $t(description) }}</p>
                    <div class="mt-7"><slot /></div>
                </div>
            </div>
        </main>
    </div>
</template>
