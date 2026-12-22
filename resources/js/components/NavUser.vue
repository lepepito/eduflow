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
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

const page = usePage();
const user = computed(() => page.props.auth.user!);
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger class="hover:bg-secondary flex w-full items-center gap-2.5 rounded-md p-2" data-test="user-menu">
            <UserInfo :name="user.name" :detail="$t(user.role_label)" />
            <ChevronsUpDown class="text-ink-soft size-4 shrink-0" aria-hidden="true" />
        </DropdownMenuTrigger>
        <DropdownMenuContent class="w-(--reka-dropdown-menu-trigger-width) min-w-60" side="top" align="start">
            <DropdownMenuLabel class="font-normal">
                <span class="block font-medium">{{ user.name }}</span>
                <span class="text-ink-soft block truncate text-sm" dir="ltr">{{ user.email }}</span>
                <span v-if="user.institution" class="text-ink-soft mt-1 block text-sm">{{ $join(user.institution.name, user.institution.city) }}</span>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuItem as-child>
                <Link :href="edit()" class="w-full"><Settings />{{ $t('Paramètres') }}</Link>
            </DropdownMenuItem>
            <DropdownMenuItem as-child>
                <Link :href="logout()" as="button" class="w-full" data-test="logout-button" @click="router.flushAll()">
                    <LogOut class="rtl:rotate-180" />{{ $t('Se déconnecter') }}
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
