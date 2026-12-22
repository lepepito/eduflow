<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import messages from '@/routes/messages';

/** Accès à la messagerie, avec le nombre de conversations non lues. */
const page = usePage();
const unread = computed(() => page.props.mail);
</script>

<template>
    <Button v-if="unread !== null" variant="ghost" size="icon" class="relative" as-child>
        <Link
            :href="messages.index()"
            :aria-label="
                unread > 0
                    ? $tn(unread, ':count conversation non lue', ':count conversations non lues')
                    : $t('Messages')
            "
        >
            <Mail class="size-5" />
            <span
                v-if="unread > 0"
                class="absolute end-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-margin px-1 text-[0.6875rem] leading-none font-bold text-white tabular"
                >{{ unread }}</span
            >
        </Link>
    </Button>
</template>
