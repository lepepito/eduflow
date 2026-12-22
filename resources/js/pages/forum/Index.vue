<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Check, Lock, Pin } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatRelative } from '@/lib/format';
import forum from '@/routes/forum';
import learn from '@/routes/learn';
import teach from '@/routes/teach';

const props = defineProps<{
    course: { title: string; slug: string; code: string; cover: string };
    threads: {
        id: number;
        title: string;
        is_pinned: boolean;
        is_locked: boolean;
        last_post_at: string;
        author: string;
        replies: number;
        is_solved: boolean;
    }[];
    isLearner: boolean;
    isOwner: boolean;
}>();
const page = usePage();
const back = computed(() => {
    const { slug, title } = props.course;

    if (props.isLearner) {
        return { label: title, href: learn.courses.show(slug) };
    }

    if (page.props.auth.user!.roles.includes('trainer')) {
        return { label: title, href: props.isOwner ? teach.content.show(slug) : teach.learners.index(slug) };
    }

    return { label: title, href: page.props.auth.user!.home };
});
const isWriting = ref(false);
const form = useForm({ title: '', body: '' });
</script>

<template>
    <Head :title="$t('Forum : :course', { course: course.title })" />
    <PageHeader :title="$t('Forum')" :back="back">
        <template #actions
            ><Button v-if="!isWriting" @click="isWriting = true">{{ $t('Poser une question') }}</Button></template
        >
    </PageHeader>

    <form
        v-if="isWriting"
        class="mb-10 grid gap-5 border border-rule-strong p-5 sm:p-6"
        @submit.prevent="form.submit(forum.store(course.slug))"
    >
        <Field :label="$t('Votre question en une phrase')" for="title" :error="form.errors.title"
            ><Input id="title" v-model="form.title" v-focus required maxlength="200"
        /></Field>
        <Field
            :label="$t('Détails')"
            for="body"
            :hint="$t('Dites ce que vous avez essayé et ce qui bloque.')"
            :error="form.errors.body"
            ><Textarea id="body" v-model="form.body" required maxlength="5000" class="min-h-32"
        /></Field>
        <div class="flex gap-2">
            <Button type="submit" :disabled="form.processing">{{ $t('Publier la question') }}</Button
            ><Button type="button" variant="ghost" @click="isWriting = false">{{ $t('Annuler') }}</Button>
        </div>
    </form>

    <EmptyState
        v-if="threads.length === 0"
        :title="$t('Aucune question pour l\'instant')"
        :body="$t('Posez la première : les réponses serviront à tout le groupe.')"
    />
    <ul v-else class="border-t border-rule-strong">
        <li v-for="thread in threads" :key="thread.id" class="group relative flex items-start gap-4 border-b py-4">
            <div class="min-w-0 flex-1">
                <Link
                    :href="forum.show({ course: course.slug, thread: thread.id })"
                    class="text-lg leading-snug font-medium group-hover:text-pen-blue after:absolute after:inset-0"
                    >{{ thread.title }}</Link
                >
                <p class="text-sm text-ink-soft">{{ $join(thread.author, formatRelative(thread.last_post_at)) }}</p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <StatusTag v-if="thread.is_pinned"><Pin />{{ $t('Épinglé') }}</StatusTag>
                <StatusTag v-if="thread.is_locked"><Lock />{{ $t('Fermé') }}</StatusTag>
                <StatusTag v-if="thread.is_solved" tone="green"><Check />{{ $t('Résolu') }}</StatusTag>
                <span class="text-sm text-ink-soft tabular">{{
                    $tn(thread.replies, ':count réponse', ':count réponses')
                }}</span>
            </div>
        </li>
    </ul>
</template>
