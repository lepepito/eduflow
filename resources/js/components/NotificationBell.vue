<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { formatRelative } from '@/lib/format';
import { http } from '@/lib/http';
import { index, read } from '@/routes/notifications';

type Notice = { id: string; title: string; body: string; url: string | null; is_read: boolean; created_at: string };

const page = usePage();
const unread = computed(() => page.props.unread);
const notices = ref<Notice[] | null>(null);

async function open(isOpen: boolean) {
    if (!isOpen) {
        return;
    }

    notices.value = await http<Notice[]>('GET', index.url());

    if (unread.value > 0) {
        await http('POST', read.url());
        router.reload({ only: ['unread'] });
    }
}
</script>

<template>
    <DropdownMenu @update:open="open">
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                class="relative"
                :aria-label="unread > 0 ? $tn(unread, ':count notification non lue', ':count notifications non lues') : $t('Notifications')"
            >
                <Bell class="size-5" />
                <span
                    v-if="unread > 0"
                    class="bg-margin tabular absolute end-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[0.6875rem] leading-none font-bold text-white"
                    >{{ unread }}</span
                >
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-88 max-w-[calc(100vw-2rem)] p-0">
            <p class="border-b px-4 py-3 font-bold">{{ $t('Notifications') }}</p>
            <p v-if="notices === null" class="text-ink-soft px-4 py-6 text-sm">{{ $t('Chargement…') }}</p>
            <p v-else-if="notices.length === 0" class="text-ink-soft px-4 py-6 text-sm">
                {{ $t('Rien de nouveau. Les notes, réponses et annonces arriveront ici.') }}
            </p>
            <ul v-else class="max-h-96 divide-y overflow-y-auto">
                <li v-for="notice in notices" :key="notice.id">
                    <component :is="notice.url ? Link : 'div'" :href="notice.url ?? undefined" class="hover:bg-tint block px-4 py-3">
                        <span class="flex items-baseline justify-between gap-3">
                            <span class="font-medium" :class="{ 'text-pen-blue': !notice.is_read }">{{ notice.title }}</span>
                            <span class="text-ink-soft shrink-0 text-xs">{{ formatRelative(notice.created_at) }}</span>
                        </span>
                        <span class="text-ink-soft mt-0.5 block text-sm">{{ notice.body }}</span>
                    </component>
                </li>
            </ul>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
