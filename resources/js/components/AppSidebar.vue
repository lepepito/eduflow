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
const sections = computed(() => navigationFor(user.value.roles, page.props.pending));
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

// La page d'accueil d'un espace est le préfixe de toutes les autres : elle n'est active que sur elle-même.
const isActive = (href: string, isHome: boolean) => (isHome ? isCurrentUrl(href) : isCurrentOrParentUrl(href));
</script>

<template>
    <div class="flex h-full flex-col bg-tint seyes-faint [--cell:2.5rem]">
        <Link
            :href="user.home"
            class="flex h-20 shrink-0 items-center border-b border-rule bg-tint px-5"
            :aria-label="$join('EduFlow', $t('Accueil'))"
        >
            <AppLogo />
        </Link>

        <nav class="min-h-0 flex-1 overflow-y-auto pb-6" :aria-label="$t('Navigation principale')">
            <template v-for="section in sections" :key="section.role">
                <p v-if="sections.length > 1" class="flex h-10 items-end px-5 pb-1 text-sm text-ink-soft">
                    {{ $t(section.label) }}
                </p>
                <ul>
                    <li v-for="item in section.items" :key="item.title" class="h-10">
                        <Link
                            :href="item.href"
                            class="group flex h-full items-end gap-3 px-5 pb-[3px]"
                            :aria-current="isActive(toUrl(item.href), item.isHome === true) ? 'page' : undefined"
                        >
                            <component
                                :is="item.icon"
                                class="mb-[3px] size-[1.125rem] shrink-0 text-ink-soft group-hover:text-pen-blue group-aria-[current=page]:text-ink"
                                aria-hidden="true"
                            />
                            <span
                                class="-mx-1.5 px-1.5 leading-6 group-hover:text-pen-blue group-aria-[current=page]:marker group-aria-[current=page]:font-bold group-aria-[current=page]:text-ink"
                            >
                                {{ $t(item.title) }}
                            </span>
                            <span
                                v-if="item.count"
                                class="ms-auto mb-0.5 rounded-full bg-pen-red px-1.5 text-xs leading-5 font-bold text-primary-foreground tabular"
                                >{{ item.count }}</span
                            >
                        </Link>
                    </li>
                </ul>
            </template>
        </nav>

        <div class="border-t bg-tint p-2"><NavUser /></div>
    </div>
</template>
