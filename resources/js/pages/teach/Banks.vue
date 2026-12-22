<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import teach from '@/routes/teach';

defineProps<{
    banks: { id: number; title: string; questions_count: number; course: { title: string; cover: string } | null }[];
    courses: { id: number; title: string }[];
}>();
const isOpen = ref(false);
const form = useForm<{ title: string; course_id: number | null }>({ title: '', course_id: null });
</script>

<template>
    <Head :title="$t('Banques de questions')" />
    <PageHeader
        :title="$t('Banques de questions')"
        :description="
            $t('Les sujets sont tirés de ces banques. Énoncés et corrigés sont chiffrés dans la base de données.')
        "
    >
        <template #actions>
            <Dialog v-model:open="isOpen">
                <DialogTrigger as-child
                    ><Button><Plus />{{ $t('Nouvelle banque') }}</Button></DialogTrigger
                >
                <DialogContent>
                    <form class="grid gap-5" @submit.prevent="form.submit(teach.banks.store())">
                        <DialogHeader
                            ><DialogTitle>{{ $t('Nouvelle banque') }}</DialogTitle
                            ><DialogDescription>{{
                                $t('Rattachée à un cours, elle est partagée avec ses autres formateurs.')
                            }}</DialogDescription></DialogHeader
                        >
                        <Field :label="$t('Titre')" for="title" :error="form.errors.title"
                            ><Input id="title" v-model="form.title" required maxlength="150"
                        /></Field>
                        <Field :label="$t('Cours')" for="course" :error="form.errors.course_id"
                            ><NativeSelect id="course" v-model="form.course_id"
                                ><option :value="null">{{ $t('Aucun, pour moi seul') }}</option>
                                <option v-for="course in courses" :key="course.id" :value="course.id">
                                    {{ course.title }}
                                </option></NativeSelect
                            ></Field
                        >
                        <DialogFooter
                            ><Button type="submit" :disabled="form.processing">{{
                                $t('Créer la banque')
                            }}</Button></DialogFooter
                        >
                    </form>
                </DialogContent>
            </Dialog>
        </template>
    </PageHeader>
    <EmptyState
        v-if="banks.length === 0"
        :title="$t('Aucune banque')"
        :body="$t('Créez-en une par matière, puis classez les questions par thème et par difficulté.')"
    />
    <ul v-else class="border-t border-rule-strong">
        <li v-for="bank in banks" :key="bank.id" class="group relative flex items-center gap-4 border-b py-3">
            <CourseCover :title="bank.title" :cover="bank.course?.cover ?? 'bleu'" size="sm" />
            <div class="min-w-0 flex-1">
                <Link
                    :href="teach.banks.show(bank.id)"
                    class="font-medium group-hover:text-pen-blue after:absolute after:inset-0"
                    >{{ bank.title }}</Link
                >
                <p class="text-sm text-ink-soft">{{ bank.course?.title ?? $t('Banque personnelle') }}</p>
            </div>
            <span class="text-sm text-ink-soft">{{
                $tn(bank.questions_count, ':count question', ':count questions')
            }}</span>
        </li>
    </ul>
</template>
