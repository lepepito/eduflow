<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    EllipsisVertical,
    GripVertical,
    KeyRound,
    Lock,
    Pencil,
    Plus,
    Trash2,
    TriangleAlert,
} from '@lucide/vue';
import { reactive, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import LessonIcon from '@/components/LessonIcon.vue';
import RuleBuilder from '@/components/rules/RuleBuilder.vue';
import StatusTag from '@/components/StatusTag.vue';
import type { CourseHeader } from '@/components/teach/CourseShell.vue';
import CourseShell from '@/components/teach/CourseShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { formatDate, formatDuration } from '@/lib/format';
import type { Rule, RuleReferences } from '@/lib/rules';
import teach from '@/routes/teach';
import type { LessonType } from '@/types';

type LessonRow = {
    id: number;
    key: string;
    title: string;
    type: LessonType;
    duration_min: number;
    is_required: boolean;
    has_rule: boolean;
};
type ModuleRow = { id: number; title: string; unlock_rule: Rule | null; lessons: LessonRow[] };

const props = defineProps<{
    course: CourseHeader;
    version: { id: number; number: number; status: string; published_at: string | null; is_draft: boolean };
    versions: { id: number; number: number; status: string; published_at: string | null }[];
    modules: ModuleRow[];
    problems: string[];
    references: RuleReferences;
}>();

const slug = props.course.slug;
const keep = { preserveScroll: true };

// Plan modifiable sur place. Le serveur reçoit l'ordre complet après chaque déplacement.
const plan = ref<ModuleRow[]>([]);
watch(
    () => props.modules,
    (modules) => (plan.value = JSON.parse(JSON.stringify(modules))),
    { immediate: true },
);
const saveOrder = () =>
    router.put(
        teach.content.reorder.url(slug),
        {
            modules: plan.value.map((module) => ({
                id: module.id,
                lessons: module.lessons.map((lesson) => lesson.id),
            })),
        },
        keep,
    );

const moveModule = (index: number, step: number) => {
    const [module] = plan.value.splice(index, 1);
    plan.value.splice(index + step, 0, module);
    saveOrder();
};

/** Monte ou descend une leçon, en passant au module voisin aux extrémités. */
function moveLesson(moduleIndex: number, index: number, step: number) {
    const module = plan.value[moduleIndex];
    const target = index + step;

    if (target < 0 || target >= module.lessons.length) {
        const neighbour = plan.value[moduleIndex + step];

        if (!neighbour) {
            return;
        }

        const [lesson] = module.lessons.splice(index, 1);
        neighbour.lessons.splice(step < 0 ? neighbour.lessons.length : 0, 0, lesson);
    } else {
        const [lesson] = module.lessons.splice(index, 1);
        module.lessons.splice(target, 0, lesson);
    }

    saveOrder();
}

const dragged = ref<LessonRow | null>(null);
function dragOver(module: ModuleRow, index: number) {
    const lesson = dragged.value;

    if (!lesson || module.lessons[index] === lesson) {
        return;
    }

    plan.value.forEach((other) => (other.lessons = other.lessons.filter((item) => item !== lesson)));
    module.lessons.splice(index, 0, lesson);
}
const drop = () => {
    if (dragged.value) {
        dragged.value = null;
        saveOrder();
    }
};

const newModule = useForm({ title: '' });
const addModule = () =>
    newModule.submit(teach.content.modules.store(slug), { ...keep, onSuccess: () => newModule.reset() });

const types: { value: LessonType; label: string }[] = [
    { value: 'text', label: 'Leçon écrite' },
    { value: 'video', label: 'Vidéo' },
    { value: 'document', label: 'Document PDF' },
    { value: 'quiz', label: 'Quiz' },
];
const newLesson = reactive({ module: null as number | null });
const lessonForm = useForm<{ title: string; type: LessonType }>({ title: '', type: 'text' });
const openLesson = (module: number, type: LessonType) => {
    newLesson.module = module;
    lessonForm.type = type;
    lessonForm.title = '';
};
const addLesson = () => lessonForm.submit(teach.lessons.store({ course: slug, module: newLesson.module! }));

const editing = ref<ModuleRow | null>(null);
const moduleForm = useForm<{ title: string; unlock_rule: Rule | null }>({ title: '', unlock_rule: null });
const openModule = (module: ModuleRow) => {
    moduleForm.title = module.title;
    moduleForm.unlock_rule = module.unlock_rule;
    editing.value = module;
};
const saveModule = () =>
    moduleForm.submit(teach.content.modules.update({ course: slug, module: editing.value!.id }), {
        ...keep,
        onSuccess: () => (editing.value = null),
    });
const removeModule = (module: ModuleRow) =>
    router.delete(teach.content.modules.destroy.url({ course: slug, module: module.id }), keep);
const removeLesson = (lesson: LessonRow) =>
    router.delete(teach.lessons.destroy.url({ course: slug, lesson: lesson.id }), keep);

const publish = useForm({});
</script>

<template>
    <Head :title="course.title" />
    <CourseShell :course="course" />

    <div class="mb-8 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border border-rule-strong p-4 sm:px-6">
        <div>
            <p class="font-bold">
                {{ $t('Version :n', { n: version.number }) }}
                <StatusTag :tone="version.is_draft ? 'amber' : 'green'">{{
                    version.is_draft ? $t('Brouillon') : $t('Publiée')
                }}</StatusTag>
            </p>
            <p class="text-sm text-ink-soft">
                {{
                    version.is_draft
                        ? $t('Les apprenants ne voient pas ces changements tant que vous ne publiez pas.')
                        : $t('En ligne depuis le :date. Pour la modifier, ouvrez une nouvelle version.', {
                              date: formatDate(version.published_at),
                          })
                }}
            </p>
        </div>
        <Button
            v-if="version.is_draft"
            :disabled="problems.length > 0 || publish.processing"
            @click="publish.submit(teach.content.publish(slug), keep)"
            >{{ $t('Publier la version :n', { n: version.number }) }}</Button
        >
        <Button v-else :disabled="publish.processing" @click="publish.submit(teach.content.draft(slug), keep)"
            ><Pencil />{{ $t('Modifier le cours') }}</Button
        >
    </div>

    <div v-if="problems.length && modules.length" class="mb-8 border-s-4 border-pen-red ps-4" role="status">
        <p class="flex items-center gap-2 font-bold text-pen-red">
            <TriangleAlert class="size-4" aria-hidden="true" />{{ $t('À régler avant de publier') }}
        </p>
        <ul class="mt-1">
            <li v-for="problem in problems" :key="problem">{{ problem }}</li>
        </ul>
    </div>

    <EmptyState
        v-if="plan.length === 0"
        class="mb-8"
        :title="$t('Le plan est vide')"
        :body="$t('Ajoutez un premier module, puis des leçons à l\'intérieur.')"
    />

    <ol class="space-y-8" @dragover.prevent @drop.prevent="drop">
        <li v-for="(module, moduleIndex) in plan" :key="module.id">
            <div class="flex items-center gap-2 border-b border-rule-strong pb-2">
                <h2 class="min-w-0 flex-1 text-lg font-bold">{{ moduleIndex + 1 }}. {{ module.title }}</h2>
                <StatusTag v-if="module.unlock_rule" tone="amber"><Lock />{{ $t('Conditions') }}</StatusTag>
                <template v-if="version.is_draft">
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child
                            ><Button variant="outline" size="sm"><Plus />{{ $t('Leçon') }}</Button></DropdownMenuTrigger
                        >
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                v-for="type in types"
                                :key="type.value"
                                @select="openLesson(module.id, type.value)"
                                ><LessonIcon :type="type.value" />{{ $t(type.label) }}</DropdownMenuItem
                            >
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child
                            ><Button variant="ghost" size="icon-sm" :aria-label="$t('Actions du module')"
                                ><EllipsisVertical /></Button
                        ></DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem @select="openModule(module)"
                                ><KeyRound />{{ $t('Titre et conditions') }}</DropdownMenuItem
                            >
                            <DropdownMenuItem :disabled="moduleIndex === 0" @select="moveModule(moduleIndex, -1)"
                                ><ArrowUp />{{ $t('Monter') }}</DropdownMenuItem
                            >
                            <DropdownMenuItem
                                :disabled="moduleIndex === plan.length - 1"
                                @select="moveModule(moduleIndex, 1)"
                                ><ArrowDown />{{ $t('Descendre') }}</DropdownMenuItem
                            >
                            <DropdownMenuSeparator />
                            <DropdownMenuItem class="text-pen-red" @select="removeModule(module)"
                                ><Trash2 />{{ $t('Supprimer') }}</DropdownMenuItem
                            >
                        </DropdownMenuContent>
                    </DropdownMenu>
                </template>
            </div>
            <p v-if="module.lessons.length === 0" class="py-3 text-ink-soft" @dragenter="dragOver(module, 0)">
                {{ $t('Aucune leçon dans ce module.') }}
            </p>
            <ol>
                <li
                    v-for="(lesson, index) in module.lessons"
                    :key="lesson.id"
                    class="group flex items-center gap-3 border-b py-2"
                    :class="{ 'bg-pen-blue-soft': dragged === lesson }"
                    :draggable="version.is_draft"
                    @dragstart="dragged = lesson"
                    @dragenter="dragOver(module, index)"
                    @dragend="drop"
                >
                    <GripVertical v-if="version.is_draft" class="size-4 cursor-grab text-ink-soft" aria-hidden="true" />
                    <LessonIcon :type="lesson.type" class="text-ink-soft" />
                    <Link
                        v-if="version.is_draft"
                        :href="teach.lessons.edit({ course: slug, lesson: lesson.id })"
                        class="min-w-0 flex-1 font-medium hover:text-pen-blue"
                        >{{ lesson.title }}</Link
                    >
                    <span v-else class="min-w-0 flex-1">{{ lesson.title }}</span>
                    <Lock
                        v-if="lesson.has_rule"
                        class="size-4 shrink-0 text-pen-amber"
                        role="img"
                        :aria-label="$t('Soumise à des conditions')"
                    />
                    <span v-if="!lesson.is_required" class="text-sm text-ink-soft">{{ $t('facultative') }}</span>
                    <span class="w-16 text-end text-sm text-ink-soft tabular">{{
                        formatDuration(lesson.duration_min)
                    }}</span>
                    <DropdownMenu v-if="version.is_draft">
                        <DropdownMenuTrigger as-child
                            ><Button variant="ghost" size="icon-sm" :aria-label="$t('Actions de la leçon')"
                                ><EllipsisVertical /></Button
                        ></DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem as-child
                                ><Link :href="teach.lessons.edit({ course: slug, lesson: lesson.id })" class="w-full"
                                    ><Pencil />{{ $t('Modifier') }}</Link
                                ></DropdownMenuItem
                            >
                            <DropdownMenuItem
                                :disabled="moduleIndex === 0 && index === 0"
                                @select="moveLesson(moduleIndex, index, -1)"
                                ><ArrowUp />{{ $t('Monter') }}</DropdownMenuItem
                            >
                            <DropdownMenuItem
                                :disabled="moduleIndex === plan.length - 1 && index === module.lessons.length - 1"
                                @select="moveLesson(moduleIndex, index, 1)"
                                ><ArrowDown />{{ $t('Descendre') }}</DropdownMenuItem
                            >
                            <DropdownMenuSeparator />
                            <DropdownMenuItem class="text-pen-red" @select="removeLesson(lesson)"
                                ><Trash2 />{{ $t('Supprimer') }}</DropdownMenuItem
                            >
                        </DropdownMenuContent>
                    </DropdownMenu>
                </li>
            </ol>
        </li>
    </ol>

    <form v-if="version.is_draft" class="mt-8 flex max-w-lg gap-2" @submit.prevent="addModule">
        <Input
            v-model="newModule.title"
            required
            maxlength="150"
            :aria-label="$t('Titre du nouveau module')"
            :placeholder="$t('Titre du nouveau module')"
        />
        <Button type="submit" variant="outline" :disabled="newModule.processing"
            ><Plus />{{ $t('Ajouter le module') }}</Button
        >
    </form>

    <details v-if="versions.length > 1" class="mt-12 text-sm text-ink-soft">
        <summary class="w-fit cursor-pointer">{{ $t('Historique des versions') }}</summary>
        <ul class="mt-2">
            <li v-for="item in versions" :key="item.id">
                {{
                    $join(
                        $t('Version :n', { n: item.number }),
                        item.published_at
                            ? $t('publiée le :date', { date: formatDate(item.published_at) })
                            : $t('en brouillon'),
                    )
                }}
            </li>
        </ul>
    </details>

    <Dialog :open="newLesson.module !== null" @update:open="newLesson.module = null">
        <DialogContent>
            <form class="grid gap-5" @submit.prevent="addLesson">
                <DialogHeader>
                    <DialogTitle>{{
                        $t('Ajouter : :type', { type: $t(types.find((type) => type.value === lessonForm.type)!.label) })
                    }}</DialogTitle>
                    <DialogDescription>{{ $t("Vous écrirez son contenu à l'étape suivante.") }}</DialogDescription>
                </DialogHeader>
                <Input
                    v-model="lessonForm.title"
                    v-focus
                    required
                    maxlength="150"
                    :aria-label="$t('Titre de la leçon')"
                    :placeholder="$t('Titre de la leçon')"
                />
                <DialogFooter
                    ><Button type="submit" :disabled="lessonForm.processing">{{
                        $t('Créer et ouvrir')
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>

    <Dialog :open="editing !== null" @update:open="editing = null">
        <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-3xl">
            <form v-if="editing" class="grid gap-5" @submit.prevent="saveModule">
                <DialogHeader>
                    <DialogTitle>{{ $t('Module') }}</DialogTitle>
                    <DialogDescription>{{
                        $t("Les conditions d'un module s'ajoutent à celles de chacune de ses leçons.")
                    }}</DialogDescription>
                </DialogHeader>
                <Input v-model="moduleForm.title" required maxlength="150" :aria-label="$t('Titre du module')" />
                <RuleBuilder v-model="moduleForm.unlock_rule" :references="references" />
                <DialogFooter>
                    <Button type="button" variant="ghost" @click="editing = null">{{ $t('Annuler') }}</Button>
                    <Button type="submit" :disabled="moduleForm.processing">{{ $t('Enregistrer') }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
