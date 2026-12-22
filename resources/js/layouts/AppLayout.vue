<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CloudOff, Menu } from '@lucide/vue';
import { onUnmounted, ref } from 'vue';
import AppSidebar from '@/components/AppSidebar.vue';
import LocaleMenu from '@/components/LocaleMenu.vue';
import MailButton from '@/components/MailButton.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { Toaster } from '@/components/ui/sonner';
import { useLocale } from '@/lib/i18n';
import { isOnline } from '@/lib/offline';

const { isRtl } = useLocale();
const isMenuOpen = ref(false);
onUnmounted(router.on('navigate', () => (isMenuOpen.value = false)));
</script>

<template>
    <div class="min-h-svh lg:grid lg:grid-cols-[15.5rem_minmax(0,1fr)]">
        <a
            href="#contenu"
            class="sr-only z-50 rounded bg-paper px-4 py-2 focus:not-sr-only focus:fixed focus:start-4 focus:top-4"
            >{{ $t('Aller au contenu') }}</a
        >

        <aside class="sticky top-0 hidden h-svh border-e-2 border-margin lg:block">
            <AppSidebar />
        </aside>

        <div class="flex min-w-0 flex-col">
            <header class="flex h-14 items-center gap-1 px-3 sm:px-8">
                <Sheet v-model:open="isMenuOpen">
                    <SheetTrigger as-child>
                        <Button variant="ghost" size="icon" class="lg:hidden" :aria-label="$t('Ouvrir le menu')"
                            ><Menu class="size-5"
                        /></Button>
                    </SheetTrigger>
                    <SheetContent
                        :side="isRtl ? 'right' : 'left'"
                        class="w-72 border-e-2 border-margin p-0 [&>button]:hidden"
                        :aria-describedby="undefined"
                    >
                        <SheetTitle class="sr-only">{{ $t('Menu') }}</SheetTitle>
                        <AppSidebar />
                    </SheetContent>
                </Sheet>
                <div class="ms-auto flex items-center gap-0.5">
                    <LocaleMenu />
                    <ThemeToggle />
                    <MailButton />
                    <NotificationBell />
                </div>
            </header>
            <p
                v-if="!isOnline"
                class="flex items-center gap-2 bg-marker px-4 py-2 text-sm text-ink sm:px-8"
                role="status"
            >
                <CloudOff class="size-4 shrink-0" aria-hidden="true" />{{
                    $t('Hors ligne. Les leçons gardées sur cet appareil restent lisibles.')
                }}
            </p>
            <main id="contenu" class="mx-auto w-full max-w-6xl flex-1 px-4 pt-2 pb-20 sm:px-8" tabindex="-1">
                <slot />
            </main>
        </div>
        <Toaster position="bottom-right" />
    </div>
</template>
