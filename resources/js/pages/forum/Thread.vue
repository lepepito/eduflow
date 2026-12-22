<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowBigUp, Check, EyeOff, Lock, Pin } from '@lucide/vue';
import { onMounted, onUnmounted } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { echo } from '@/lib/echo';
import { formatRelative } from '@/lib/format';
import forum from '@/routes/forum';

const props = defineProps<{
    course: { title: string; slug: string };
    thread: { id: number; title: string; is_pinned: boolean; is_locked: boolean; solution_post_id: number | null };
    posts: {
        id: number;
        body: string | null;
        votes_count: number;
        created_at: string;
        is_hidden: boolean;
        author: string;
        author_role: string | null;
        is_mine: boolean;
        has_voted: boolean;
    }[];
    can: { moderate: boolean; solve: boolean };
}>();

const params = { course: props.course.slug, thread: props.thread.id };
const options = { preserveScroll: true };
const reply = useForm({ body: '' });
const act = (action: 'vote' | 'solution' | 'hide', post: number) =>
    router.post(forum[action].url({ ...params, post }), {}, options);
const moderate = (change: Record<string, boolean>) => router.put(forum.moderate.url(params), change, options);

// Les réponses des autres s'ajoutent d'elles-mêmes, sans toucher à celle que l'on est en train d'écrire.
const channel = `forum.${props.thread.id}`;
onMounted(() =>
    echo()
        .private(channel)
        .listen('.changed', () => router.reload({ only: ['thread', 'posts'] })),
);
onUnmounted(() => echo().leave(channel));
</script>

<template>
    <Head :title="thread.title" />
    <PageHeader
        :title="thread.title"
        :back="{ label: $t('Forum : :course', { course: course.title }), href: forum.index(course.slug) }"
    >
        <template v-if="can.moderate" #actions>
            <Button variant="outline" size="sm" @click="moderate({ is_pinned: !thread.is_pinned })"
                ><Pin />{{ thread.is_pinned ? $t('Désépingler') : $t('Épingler') }}</Button
            >
            <Button variant="outline" size="sm" @click="moderate({ is_locked: !thread.is_locked })"
                ><Lock />{{ thread.is_locked ? $t('Rouvrir') : $t('Fermer') }}</Button
            >
        </template>
    </PageHeader>

    <ol class="max-w-3xl border-t border-rule-strong">
        <li
            v-for="(post, index) in posts"
            :key="post.id"
            class="grid grid-cols-[3rem_minmax(0,1fr)] gap-x-4 border-b py-5"
            :class="{ faded: post.is_hidden }"
        >
            <div class="text-center">
                <button
                    type="button"
                    :disabled="post.is_mine"
                    :aria-pressed="post.has_voted"
                    :aria-label="$tn(post.votes_count, ':count vote, message utile', ':count votes, message utile')"
                    class="mx-auto flex flex-col items-center"
                    :class="post.has_voted ? 'text-pen-blue' : 'text-ink-soft enabled:hover:text-pen-blue'"
                    @click="act('vote', post.id)"
                >
                    <ArrowBigUp class="size-6" :class="{ 'fill-current': post.has_voted }" /><span
                        class="text-sm font-bold tabular"
                        >{{ post.votes_count }}</span
                    >
                </button>
            </div>
            <div class="min-w-0">
                <p class="flex flex-wrap items-center gap-x-2 text-sm">
                    <strong class="text-base">{{ post.author }}</strong>
                    <StatusTag v-if="post.author_role" tone="blue">{{ $t(post.author_role) }}</StatusTag>
                    <span class="text-ink-soft">{{ formatRelative(post.created_at) }}</span>
                    <StatusTag v-if="thread.solution_post_id === post.id" tone="green"
                        ><Check />{{ $t('Solution') }}</StatusTag
                    >
                </p>
                <p v-if="post.body !== null" dir="auto" class="mt-2 [overflow-wrap:anywhere] whitespace-pre-line">
                    {{ post.body }}
                </p>
                <p v-else class="mt-2 text-ink-soft italic">{{ $t('Ce message a été masqué par un modérateur.') }}</p>
                <div v-if="index > 0 && (can.solve || can.moderate)" class="mt-3 flex gap-4 text-sm">
                    <button
                        v-if="can.solve"
                        type="button"
                        class="text-ink-soft underline underline-offset-4 hover:text-pen-green"
                        @click="act('solution', post.id)"
                    >
                        {{ thread.solution_post_id === post.id ? $t('Retirer la solution') : $t("C'est la solution") }}
                    </button>
                    <button
                        v-if="can.moderate"
                        type="button"
                        class="inline-flex items-center gap-1 text-ink-soft underline underline-offset-4 hover:text-pen-red"
                        @click="act('hide', post.id)"
                    >
                        <EyeOff class="size-3.5" />{{ post.is_hidden ? $t('Afficher') : $t('Masquer') }}
                    </button>
                </div>
            </div>
        </li>
    </ol>

    <p v-if="thread.is_locked && !can.moderate" class="mt-6 text-ink-soft">{{ $t('Cette discussion est fermée.') }}</p>
    <form
        v-else
        class="mt-8 max-w-3xl"
        @submit.prevent="reply.submit(forum.reply(params), { preserveScroll: true, onSuccess: () => reply.reset() })"
    >
        <label for="reply" class="font-bold">{{ $t('Votre réponse') }}</label>
        <Textarea
            id="reply"
            v-model="reply.body"
            required
            maxlength="5000"
            class="mt-2 min-h-28"
            :placeholder="$t('Pour prévenir quelqu\'un, écrivez @Prénom Nom')"
        />
        <p v-if="reply.errors.body" class="text-sm text-pen-red">{{ reply.errors.body }}</p>
        <Button type="submit" class="mt-3" :disabled="reply.processing">{{ $t('Répondre') }}</Button>
    </form>
</template>
