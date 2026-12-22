<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import CoverPicker from '@/components/teach/CoverPicker.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusTag from '@/components/StatusTag.vue';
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
import teach from '@/routes/teach';
import type { CourseCard } from '@/types';

const props = defineProps<{
    courses: (CourseCard & { learners: number; is_mine: boolean; is_published: boolean; has_draft: boolean })[];
    covers: string[];
}>();
const isOpen = ref(false);
const form = useForm({ title: '', code: '', subject: '', cover: props.covers[0] });
</script>

<template>
    <Head :title="$t('Mes cours')" />
    <PageHeader :title="$t('Mes cours')">
        <template #actions>
            <Dialog v-model:open="isOpen">
                <DialogTrigger as-child
                    ><Button><Plus />{{ $t('Créer un cours') }}</Button></DialogTrigger
                >
                <DialogContent class="sm:max-w-2xl">
                    <form
                        class="grid grid-cols-1 gap-6 sm:grid-cols-[9rem_minmax(0,1fr)]"
                        @submit.prevent="form.submit(teach.courses.store())"
                    >
                        <DialogHeader class="sm:col-span-2">
                            <DialogTitle>{{ $t('Nouveau cours') }}</DialogTitle>
                            <DialogDescription>{{
                                $t('Il reste en brouillon tant que vous ne le publiez pas.')
                            }}</DialogDescription>
                        </DialogHeader>
                        <CourseCover
                            :title="form.title || $t('Titre du cours')"
                            :code="form.code"
                            :cover="form.cover"
                            class="max-sm:hidden"
                        />
                        <div class="grid gap-4">
                            <Field :label="$t('Titre')" for="title" :error="form.errors.title"
                                ><Input id="title" v-model="form.title" required maxlength="150"
                            /></Field>
                            <div class="grid grid-cols-2 gap-4">
                                <Field :label="$t('Code')" for="code" :error="form.errors.code"
                                    ><Input
                                        id="code"
                                        v-model="form.code"
                                        required
                                        maxlength="20"
                                        placeholder="BDD-301"
                                        dir="ltr"
                                /></Field>
                                <Field :label="$t('Matière')" for="subject" :error="form.errors.subject"
                                    ><Input id="subject" v-model="form.subject" maxlength="100"
                                /></Field>
                            </div>
                            <CoverPicker v-model="form.cover" :covers="covers" />
                        </div>
                        <DialogFooter class="sm:col-span-2">
                            <Button type="button" variant="ghost" @click="isOpen = false">{{ $t('Annuler') }}</Button>
                            <Button type="submit" :disabled="form.processing">{{ $t('Créer le cours') }}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </template>
    </PageHeader>
    <div class="grid grid-cols-2 gap-x-6 gap-y-10 sm:grid-cols-3 lg:grid-cols-5">
        <article v-for="course in courses" :key="course.slug" class="group relative">
            <CourseCover
                :title="course.title"
                :code="course.code"
                :cover="course.cover"
                class="transition-transform duration-200 group-hover:-rotate-1"
            />
            <h2 class="mt-3 leading-snug font-bold">
                <Link
                    :href="course.is_mine ? teach.content.show(course.slug) : teach.learners.index(course.slug)"
                    class="group-hover:text-pen-blue after:absolute after:inset-0"
                    >{{ course.title }}</Link
                >
            </h2>
            <p class="text-sm text-ink-soft">
                {{
                    course.is_published
                        ? $tn(course.learners, ':count apprenant', ':count apprenants')
                        : $t('Jamais publié')
                }}
            </p>
            <StatusTag v-if="course.has_draft && course.is_mine" class="mt-1" tone="amber">{{
                $t('Brouillon en cours')
            }}</StatusTag>
        </article>
    </div>
</template>
