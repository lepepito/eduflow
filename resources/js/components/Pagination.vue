<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

defineProps<{ page: Omit<Paginated<unknown>, 'data'> }>();
</script>

<template>
    <nav v-if="page.last_page > 1" class="mt-6 flex items-center justify-between gap-4" :aria-label="$t('Pages')">
        <Link
            v-if="page.prev_page_url"
            :href="page.prev_page_url"
            class="text-pen-blue underline underline-offset-4"
            preserve-scroll
            >{{ $t('Page précédente') }}</Link
        ><span v-else />
        <span class="text-sm text-ink-soft tabular">{{
            $t('Page :page sur :total', { page: page.current_page, total: page.last_page })
        }}</span>
        <Link
            v-if="page.next_page_url"
            :href="page.next_page_url"
            class="text-pen-blue underline underline-offset-4"
            preserve-scroll
            >{{ $t('Page suivante') }}</Link
        ><span v-else />
    </nav>
</template>
