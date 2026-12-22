<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, X } from '@lucide/vue';
import { ref } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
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
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import manage from '@/routes/manage';

type Program = {
    id: number;
    title: string;
    description: string | null;
    is_published: boolean;
    semesters: {
        id: number;
        number: number;
        starts_at: string | null;
        ends_at: string | null;
        courses: { id: number; title: string; code: string; cover: string }[];
    }[];
};
defineProps<{ programs: Program[]; free_courses: { id: number; title: string; code: string }[] }>();

const editing = ref<Program | 'new' | null>(null);
const form = useForm({ title: '', description: '' as string | null, is_published: false });
const open = (program: Program | 'new') => {
    form.clearErrors();
    Object.assign(
        form,
        program === 'new'
            ? { title: '', description: '', is_published: false }
            : { title: program.title, description: program.description, is_published: program.is_published },
    );
    editing.value = program;
};
const save = () => {
    const target = editing.value;
    form.submit(target === 'new' || target === null ? manage.programs.store() : manage.programs.update(target.id), {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
};

const semesterOf = ref<Program | null>(null);
const semester = useForm({ starts_at: '', ends_at: '' });
const addSemester = () =>
    semester.submit(manage.semesters.store(semesterOf.value!.id), {
        preserveScroll: true,
        onSuccess: () => ((semesterOf.value = null), semester.reset()),
    });
const attach = (course: number, semesterId: number | null) =>
    router.put(manage.semesters.attach.url(), { course_id: course, semester_id: semesterId }, { preserveScroll: true });
</script>

<template>
    <Head :title="$t('Cursus')" />
    <PageHeader
        :title="$t('Cursus')"
        :description="
            $t(
                'Un cursus regroupe des cours par semestre. Un cours sans cursus reste au catalogue, en formation continue.',
            )
        "
    >
        <template #actions
            ><Button @click="open('new')"><Plus />{{ $t('Nouveau cursus') }}</Button></template
        >
    </PageHeader>
    <EmptyState
        v-if="programs.length === 0"
        :title="$t('Aucun cursus')"
        :body="$t('Créez-en un, ajoutez ses semestres, puis placez-y les cours.')"
    />

    <section v-for="program in programs" :key="program.id" class="mb-14">
        <header class="flex flex-wrap items-center gap-3">
            <h2 class="text-xl font-bold">{{ program.title }}</h2>
            <StatusTag :tone="program.is_published ? 'green' : 'neutral'">{{
                program.is_published ? $t('Publié') : $t('Non publié')
            }}</StatusTag>
            <Button variant="ghost" size="icon-sm" :aria-label="$t('Modifier')" @click="open(program)"
                ><Pencil
            /></Button>
        </header>
        <p v-if="program.description" dir="auto" class="max-w-[65ch] text-ink-soft">{{ program.description }}</p>
        <div class="mt-5 grid grid-cols-1 gap-x-10 gap-y-8 md:grid-cols-2">
            <div v-for="item in program.semesters" :key="item.id">
                <h3 class="flex items-baseline justify-between border-b border-rule-strong pb-1.5">
                    <span class="font-bold">{{ $t('Semestre :n', { n: item.number }) }}</span
                    ><span v-if="item.starts_at" class="text-sm text-ink-soft"
                        >{{ formatDate(item.starts_at, 'short') }} – {{ formatDate(item.ends_at, 'short') }}</span
                    >
                </h3>
                <ul>
                    <li v-for="course in item.courses" :key="course.id" class="flex items-center gap-3 border-b py-2">
                        <CourseCover :title="course.title" :cover="course.cover" size="sm" /><span
                            class="min-w-0 flex-1"
                            >{{ course.title }}</span
                        ><span class="text-sm text-ink-soft">{{ course.code }}</span>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="$t('Retirer :course du semestre', { course: course.title })"
                            @click="attach(course.id, null)"
                            ><X
                        /></Button>
                    </li>
                </ul>
                <NativeSelect
                    v-if="free_courses.length"
                    :model-value="''"
                    class="mt-3 max-w-72"
                    :aria-label="$t('Ajouter un cours')"
                    @update:model-value="attach(Number($event), item.id)"
                >
                    <option value="" disabled>{{ $t('Ajouter un cours') }}</option>
                    <option v-for="course in free_courses" :key="course.id" :value="course.id">
                        {{ course.title }}
                    </option>
                </NativeSelect>
            </div>
        </div>
        <Button variant="outline" size="sm" class="mt-5" @click="semesterOf = program"
            ><Plus />{{ $t('Semestre') }}</Button
        >
    </section>

    <Dialog :open="editing !== null" @update:open="editing = null">
        <DialogContent>
            <form class="grid gap-5" @submit.prevent="save">
                <DialogHeader
                    ><DialogTitle>{{ editing === 'new' ? $t('Nouveau cursus') : $t('Modifier le cursus') }}</DialogTitle
                    ><DialogDescription>{{
                        $t('Publié, il apparaît dans le catalogue.')
                    }}</DialogDescription></DialogHeader
                >
                <Field :label="$t('Titre')" for="title" :error="form.errors.title"
                    ><Input id="title" v-model="form.title" required maxlength="150"
                /></Field>
                <Field :label="$t('Description')" for="description" :error="form.errors.description"
                    ><Textarea id="description" v-model="form.description" maxlength="1000"
                /></Field>
                <label v-if="editing !== 'new'" class="flex items-center gap-3"
                    ><Switch v-model="form.is_published" />{{ $t('Publié dans le catalogue') }}</label
                >
                <DialogFooter
                    ><Button type="submit" :disabled="form.processing">{{ $t('Enregistrer') }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
    <Dialog :open="semesterOf !== null" @update:open="semesterOf = null">
        <DialogContent>
            <form class="grid gap-5" @submit.prevent="addSemester">
                <DialogHeader
                    ><DialogTitle>{{ $t('Ajouter un semestre') }}</DialogTitle
                    ><DialogDescription>{{ semesterOf?.title }}</DialogDescription></DialogHeader
                >
                <div class="grid grid-cols-2 gap-4">
                    <Field :label="$t('Début')" for="starts" :error="semester.errors.starts_at"
                        ><Input id="starts" v-model="semester.starts_at" type="date"
                    /></Field>
                    <Field :label="$t('Fin')" for="ends" :error="semester.errors.ends_at"
                        ><Input id="ends" v-model="semester.ends_at" type="date"
                    /></Field>
                </div>
                <DialogFooter
                    ><Button type="submit" :disabled="semester.processing">{{ $t('Ajouter') }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
