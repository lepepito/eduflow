<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import LocaleMenu from '@/components/LocaleMenu.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { home, login } from '@/routes';
import { index as catalog } from '@/routes/catalog';
import { lookup } from '@/routes/certificates';
import docs from '@/routes/docs';

const page = usePage();
const { isCurrentOrParentUrl } = useCurrentUrl();
const links = [
    { title: 'Catalogue', href: catalog() },
    { title: 'Vérifier un certificat', href: lookup() },
];
</script>

<template>
    <div class="flex min-h-svh flex-col">
        <header class="border-b">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-8 gap-y-1 px-4 py-2.5 sm:px-8">
                <Link :href="home()" :aria-label="$join('EduFlow', $t('Accueil'))"><AppLogo /></Link>
                <nav
                    class="order-last flex w-full gap-6 sm:order-none sm:w-auto"
                    :aria-label="$t('Navigation principale')"
                >
                    <Link
                        v-for="link in links"
                        :key="link.title"
                        :href="link.href"
                        :aria-current="isCurrentOrParentUrl(link.href) ? 'page' : undefined"
                        class="-mx-1.5 px-1.5 py-1 hover:text-pen-blue aria-[current=page]:marker aria-[current=page]:font-bold"
                        >{{ $t(link.title) }}</Link
                    >
                </nav>
                <div class="ms-auto flex items-center gap-0.5">
                    <LocaleMenu />
                    <ThemeToggle />
                    <Button as-child class="ms-2">
                        <Link v-if="page.props.auth.user" :href="page.props.auth.user.home">{{
                            $t('Mon espace')
                        }}</Link>
                        <Link v-else :href="login()">{{ $t('Se connecter') }}</Link>
                    </Button>
                </div>
            </div>
        </header>
        <main class="flex-1"><slot /></main>
        <footer class="border-t text-sm text-ink-soft">
            <div class="mx-auto flex max-w-6xl flex-wrap justify-between gap-x-8 gap-y-2 px-4 py-6 sm:px-8">
                <p>{{ $t("Projet d'études. Les établissements, les cours et les personnes sont fictifs.") }}</p>
                <nav class="flex gap-6" :aria-label="$t('Liens utiles')">
                    <Link :href="lookup()" class="underline underline-offset-4 hover:text-pen-blue">{{
                        $t('Vérifier un certificat')
                    }}</Link>
                    <Link :href="docs.api()" class="underline underline-offset-4 hover:text-pen-blue">{{
                        $t('API')
                    }}</Link>
                </nav>
            </div>
        </footer>
        <Toaster position="bottom-right" />
    </div>
</template>
