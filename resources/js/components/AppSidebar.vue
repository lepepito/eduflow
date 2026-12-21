<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavUser from '@/components/NavUser.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { navigationFor } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';

/** La marge du cahier : réglée, bordée de rouge. La page en cours est surlignée. */
const page = usePage();
const user = computed(() => page.props.auth.user!);
const sections = computed(() => navigationFor(user.value.roles, page.props.pending as Record<string, number> | undefined));
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

// La page d'accueil d'un espace est le préfixe de toutes les autres : elle n'est active que sur elle-même.
const isActive = (href: string, isHome: boolean) => (isHome ? isCurrentUrl(href) : isCurrentOrParentUrl(href));
</script>

<template>
    <div class="seyes-faint bg-tint flex h-full flex-col [--cell:2.5rem]">
        <Link :href="user.home" class="bg-tint border-rule flex h-20 shrink-0 items-center border-b px-5" :aria-label="$t('Accueil')">
            <AppLogo />
        </Link>

        <nav class="min-h-0 flex-1 overflow-y-auto pb-6" :aria-label="$t('Navigation principale')">
            <template v-for="section in sections" :key="section.role">
                <p v-if="sections.length > 1" class="text-ink-soft flex h-10 items-end px-5 pb-1 text-sm">{{ $t(section.label) }}</p>
                <ul>
                    <li v-for="item in section.items" :key="item.title" class="h-10">
                        <Link
                            :href="item.href"
                            class="group flex h-full items-end gap-3 px-5 pb-[3px]"
                            :aria-current="isActive(toUrl(item.href), item.isHome === true) ? 'page' : undefined"
                        >
                            <component
                                :is="item.icon"
                                class="text-ink-soft group-aria-[current=page]:text-ink group-hover:text-pen-blue mb-[3px] size-[1.125rem] shrink-0"
                                aria-hidden="true"
                            />
                            <span class="group-aria-[current=page]:marker group-hover:text-pen-blue group-aria-[current=page]:text-ink -mx-1.5 px-1.5 leading-6 group-aria-[current=page]:font-bold">
                                {{ $t(item.title) }}
                            </span>
                            <span v-if="item.count" class="bg-pen-red text-primary-foreground tabular ms-auto mb-0.5 rounded-full px-1.5 text-xs leading-5 font-bold">{{ item.count }}</span>
                        </Link>
                    </li>
                </ul>
            </template>
        </nav>

        <div class="bg-tint border-t p-2"><NavUser /></div>
    </div>
</template>
