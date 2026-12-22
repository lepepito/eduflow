<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, PenLine, Send } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import type { Contact } from '@/components/messages/ContactPicker.vue';
import ContactPicker from '@/components/messages/ContactPicker.vue';
import type { Message } from '@/components/messages/MessageThread.vue';
import MessageThread from '@/components/messages/MessageThread.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatRelative } from '@/lib/format';
import messages from '@/routes/messages';

/** Messagerie privée (D5) : les conversations d'un côté, celle qui est ouverte de l'autre. */
const props = defineProps<{
    conversations: {
        id: number;
        person: Contact;
        excerpt: string;
        is_mine: boolean;
        at: string;
        is_unread: boolean;
    }[];
    open: { id: number; person: Contact; can_reply: boolean; messages: Message[] } | null;
    recipient: Contact | null;
}>();
const me = usePage().props.auth.user!.id;
const person = computed(() => props.open?.person ?? props.recipient);
const isPicking = ref(false);
const first = useForm({ to: props.recipient?.id ?? 0, body: '' });
const refresh = () => router.reload({ only: ['conversations', 'mail'] });
</script>

<template>
    <Head :title="$t('Messages')" />
    <div
        class="-mx-4 grid h-[calc(100svh-5rem)] min-h-96 grid-cols-1 border-rule-strong sm:mx-0 sm:border md:grid-cols-[19rem_minmax(0,1fr)]"
    >
        <section
            class="flex min-h-0 flex-col border-e-rule-strong md:border-e"
            :class="{ 'max-md:hidden': person }"
            :aria-label="$t('Conversations')"
        >
            <header class="flex h-14 shrink-0 items-center justify-between gap-3 border-b border-rule-strong px-4">
                <h1 class="text-xl font-bold">{{ $t('Messages') }}</h1>
                <Button size="sm" @click="isPicking = true"><PenLine />{{ $t('Écrire') }}</Button>
            </header>
            <ul class="min-h-0 flex-1 overflow-y-auto">
                <li v-if="conversations.length === 0" class="p-4 text-ink-soft">
                    {{ $t('Aucune conversation. Écrivez à un formateur ou à un camarade de cours.') }}
                </li>
                <li v-for="item in conversations" :key="item.id" class="border-b">
                    <Link
                        :href="messages.show(item.id)"
                        class="block px-4 py-3 hover:bg-tint aria-[current=true]:bg-tint"
                        :aria-current="item.id === open?.id"
                    >
                        <span class="flex items-baseline justify-between gap-3">
                            <span class="truncate" :class="item.is_unread ? 'font-bold' : 'font-medium'">{{
                                item.person.name
                            }}</span>
                            <span class="shrink-0 text-xs text-ink-soft">{{ formatRelative(item.at) }}</span>
                        </span>
                        <span class="mt-0.5 flex items-center gap-2 text-sm text-ink-soft">
                            <span class="min-w-0 flex-1 truncate" dir="auto">{{
                                item.is_mine ? $t('Vous : :text', { text: item.excerpt }) : item.excerpt
                            }}</span>
                            <span
                                v-if="item.is_unread"
                                class="size-2 shrink-0 rounded-full bg-margin"
                                role="img"
                                :aria-label="$t('Non lu')"
                            />
                        </span>
                    </Link>
                </li>
            </ul>
        </section>

        <section class="flex min-h-0 min-w-0 flex-col" :class="{ 'max-md:hidden': !person }">
            <template v-if="person">
                <header class="flex h-14 shrink-0 items-center gap-3 border-b border-rule-strong px-4 sm:px-6">
                    <Link :href="messages.index()" class="md:hidden" :aria-label="$t('Toutes les conversations')"
                        ><ArrowLeft class="size-5 rtl:rotate-180"
                    /></Link>
                    <h2 class="min-w-0 truncate text-lg font-bold">{{ person.name }}</h2>
                    <span class="text-sm text-ink-soft">{{ $t(person.role) }}</span>
                </header>
                <MessageThread
                    v-if="open"
                    :id="open.id"
                    :key="open.id"
                    :me="me"
                    :initial="open.messages"
                    :can-reply="open.can_reply"
                    @elsewhere="refresh"
                    @changed="refresh"
                />
                <form
                    v-else
                    class="flex flex-1 flex-col gap-3 p-4 sm:p-6"
                    @submit.prevent="first.submit(messages.store())"
                >
                    <Textarea
                        v-model="first.body"
                        class="flex-1 resize-none"
                        required
                        maxlength="5000"
                        dir="auto"
                        autofocus
                        :aria-label="$t('Votre message')"
                        :placeholder="$t('Votre message')"
                    />
                    <InputError :message="first.errors.body" />
                    <Button type="submit" class="self-end" :disabled="first.processing || !first.body.trim()"
                        ><Send class="rtl:rotate-180" />{{ $t('Envoyer') }}</Button
                    >
                </form>
            </template>
            <div v-else class="flex flex-1 items-center justify-center seyes p-6">
                <p class="bg-paper px-5 py-3 text-ink-soft">{{ $t('Choisissez une conversation.') }}</p>
            </div>
        </section>
    </div>
    <ContactPicker v-model:open="isPicking" />
</template>
