<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronsUpDown, LogOut, Settings } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { forgetPages } from '@/lib/offline';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

const page = usePage();
const user = computed(() => page.props.auth.user!);

/** Rien de personnel ne reste sur un appareil partagé. */
function leave() {
    router.flushAll();
    void forgetPages();
}
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger
            class="flex w-full items-center gap-2.5 rounded-md p-2 hover:bg-secondary"
            data-test="user-menu"
        >
            <UserInfo :name="user.name" :detail="$t(user.role_label)" />
            <ChevronsUpDown class="size-4 shrink-0 text-ink-soft" aria-hidden="true" />
        </DropdownMenuTrigger>
        <DropdownMenuContent class="w-(--reka-dropdown-menu-trigger-width) min-w-60" side="top" align="start">
            <DropdownMenuLabel class="font-normal">
                <span class="block font-medium">{{ user.name }}</span>
                <span class="block truncate text-sm text-ink-soft" dir="ltr">{{ user.email }}</span>
                <span v-if="user.institution" class="mt-1 block text-sm text-ink-soft">{{
                    user.institution.name
                }}</span>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuItem as-child>
                <Link :href="edit()" class="w-full"><Settings />{{ $t('Paramètres') }}</Link>
            </DropdownMenuItem>
            <DropdownMenuItem as-child>
                <Link :href="logout()" as="button" class="w-full" data-test="logout-button" @click="leave">
                    <LogOut class="rtl:rotate-180" />{{ $t('Se déconnecter') }}
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
