<script setup lang="ts">
import { Send } from '@lucide/vue';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { echo, isLive } from '@/lib/echo';
import { formatDate, formatTime } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { t } from '@/lib/i18n';
import messages from '@/routes/messages';

export type Message = { id: number; conversation_id: number; user_id: number; body: string; created_at: string };

/** Une conversation ouverte. Les messages arrivent par WebSocket, ou toutes les dix secondes s'il est coupé. */
const props = defineProps<{ id: number; me: number; initial: Message[]; canReply: boolean }>();
const emit = defineEmits<{ elsewhere: []; changed: [] }>();

const list = ref([...props.initial]);
const draft = ref('');
const error = ref('');
const isSending = ref(false);
const log = ref<HTMLElement>();

/** Un titre par jour : « mardi 22 décembre ». */
const days = computed(() => {
    const groups: { day: string; items: Message[] }[] = [];

    for (const message of list.value) {
        const day = formatDate(message.created_at, 'full');

        if (groups.at(-1)?.day !== day) {
            groups.push({ day, items: [] });
        }

        groups.at(-1)!.items.push(message);
    }

    return groups;
});

const toBottom = async () => {
    await nextTick();
    log.value?.scrollTo({ top: log.value.scrollHeight });
};

function add(...arrived: Message[]) {
    const fresh = arrived.filter((message) => !list.value.some((known) => known.id === message.id));

    if (fresh.length) {
        list.value.push(...fresh);
        void toBottom();
        emit('changed');
    }
}

async function catchUp() {
    try {
        add(
            ...(await http<Message[]>('POST', messages.read.url(props.id), {
                after: list.value.at(-1)?.id ?? 0,
            })),
        );
    } catch {
        // Réseau coupé : nouvel essai au prochain passage.
    }
}

async function send() {
    const body = draft.value.trim();

    if (!body || isSending.value) {
        return;
    }

    isSending.value = true;
    error.value = '';

    try {
        add(await http<Message>('POST', messages.reply.url(props.id), { body }));
        draft.value = '';
    } catch (failure) {
        // Le texte reste dans la zone : rien n'est perdu.
        error.value = failure instanceof HttpError ? failure.message : t('Réseau coupé. Votre message est gardé ici.');
    } finally {
        isSending.value = false;
    }
}

const receive = (message: Message) => (message.conversation_id === props.id ? void catchUp() : emit('elsewhere'));
let timer = 0;
onMounted(() => {
    void toBottom();
    echo().private(`user.${props.me}`).listen('.message', receive);
    timer = window.setInterval(() => !isLive.value && !document.hidden && void catchUp(), 10_000);
});
onUnmounted(() => {
    echo().leave(`user.${props.me}`);
    window.clearInterval(timer);
});
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col">
        <div ref="log" class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-6" role="log" :aria-label="$t('Messages')">
            <section v-for="group in days" :key="group.day" class="mb-6 last:mb-0">
                <h3 class="mb-3 text-center text-sm text-ink-soft">{{ group.day }}</h3>
                <ol class="space-y-2">
                    <li
                        v-for="message in group.items"
                        :key="message.id"
                        class="flex"
                        :class="{ 'justify-end': message.user_id === me }"
                    >
                        <div
                            class="max-w-[85%] border-s-4 px-3 py-2 sm:max-w-[70%]"
                            :class="
                                message.user_id === me ? 'border-pen-blue bg-pen-blue-soft' : 'border-margin bg-tint'
                            "
                        >
                            <p dir="auto" class="[overflow-wrap:anywhere] whitespace-pre-line">{{ message.body }}</p>
                            <p class="mt-0.5 text-xs text-ink-soft tabular">
                                <span class="sr-only">{{ message.user_id === me ? $t('Vous') : '' }}</span>
                                {{ formatTime(message.created_at) }}
                            </p>
                        </div>
                    </li>
                </ol>
            </section>
        </div>
        <form v-if="canReply" class="border-t border-rule-strong p-3 sm:p-4" @submit.prevent="send">
            <div class="flex items-end gap-2">
                <Textarea
                    v-model="draft"
                    class="max-h-40 min-h-11"
                    maxlength="5000"
                    dir="auto"
                    :aria-label="$t('Votre message')"
                    :placeholder="$t('Votre message')"
                    @keydown.enter.exact.prevent="send"
                />
                <Button type="submit" size="icon" :aria-label="$t('Envoyer')" :disabled="!draft.trim() || isSending"
                    ><Send class="rtl:rotate-180"
                /></Button>
            </div>
            <p v-if="error" class="mt-1.5 text-sm text-pen-red" role="alert">{{ error }}</p>
            <p v-else class="mt-1.5 text-sm text-ink-soft max-sm:hidden">
                {{ $t('Entrée pour envoyer, Maj et Entrée pour aller à la ligne.') }}
            </p>
        </form>
        <p v-else class="border-t border-rule-strong p-4 text-ink-soft">
            {{ $t("Cette personne n'utilise plus EduFlow.") }}
        </p>
    </div>
</template>
