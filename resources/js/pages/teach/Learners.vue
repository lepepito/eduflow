<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { BellRing, Copy, EllipsisVertical, FileUp, Mail, Megaphone, Trash2, UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import SectionTitle from '@/components/SectionTitle.vue';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Progress } from '@/components/ui/progress';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatRelative } from '@/lib/format';
import messages from '@/routes/messages';
import teach from '@/routes/teach';

type Learner = {
    id: number;
    user_id: number;
    name: string;
    email: string;
    registration_number: string | null;
    group: { id: number; name: string };
    status: 'active' | 'waitlisted' | 'completed';
    percent: number;
    last_activity_at: string | null;
};
type Report = { enrolled: number; waitlisted: number; created: number; errors: string[] };
const props = defineProps<{
    course: CourseHeader;
    groups: { id: number; name: string; enrollments_count: number }[];
    learners: Learner[];
    codes: {
        id: number;
        code: string;
        group: string;
        quota: number | null;
        used_count: number;
        expires_at: string | null;
        is_usable: boolean;
    }[];
    seats_left: number | null;
    announcements: { id: number; title: string; created_at: string; group: string | null }[];
    can_reach_all: boolean;
}>();

const slug = props.course.slug;
const keep = { preserveScroll: true };
const search = ref('');
const group = ref<number | ''>('');
const shown = computed(() => {
    const words = search.value.toLowerCase().trim();

    return props.learners.filter(
        (learner) =>
            (group.value === '' || learner.group.id === group.value) &&
            `${learner.name} ${learner.email} ${learner.registration_number}`.toLowerCase().includes(words),
    );
});

const isAdding = ref(false);
const adding = useForm({ email: '', group_id: props.groups[0]?.id ?? null });
const importing = useForm<{ file: File | null; group_id: number | null }>({
    file: null,
    group_id: props.groups[0]?.id ?? null,
});
const report = ref<Report | null>(null);
const page = usePage();
const runImport = () =>
    importing.submit(teach.learners.import(slug), {
        ...keep,
        forceFormData: true,
        onSuccess: () => {
            report.value = (page.flash as { import?: Report }).import ?? null;
            importing.reset('file');
        },
    });

const isAnnouncing = ref(false);
const announcing = useForm<{ title: string; body: string; group_id: number | null }>({
    title: '',
    body: '',
    group_id: props.can_reach_all ? null : (props.groups[0]?.id ?? null),
});
const announce = () =>
    announcing.submit(teach.announcements.store(slug), {
        ...keep,
        onSuccess: () => {
            announcing.reset();
            isAnnouncing.value = false;
        },
    });

const newGroup = useForm({ name: '' });
const newCode = useForm({ group_id: props.groups[0]?.id ?? null, quota: 30 as number | null, expires_at: '' });
const { copy } = useClipboard();
const params = (learner: Learner) => ({ course: slug, enrollment: learner.id });
</script>

<template>
    <Head :title="$t('Apprenants : :course', { course: course.title })" />
    <CourseShell :course="course" />

    <EmptyState
        v-if="groups.length === 0"
        :title="$t('Créez d\'abord un groupe')"
        :body="$t('Chaque apprenant appartient à un groupe. Vous ne voyez que les groupes que vous animez.')"
    >
        <form
            class="flex gap-2"
            @submit.prevent="newGroup.submit(teach.groups.store(slug), { ...keep, onSuccess: () => newGroup.reset() })"
        >
            <Input
                v-model="newGroup.name"
                required
                maxlength="100"
                :aria-label="$t('Nom du groupe')"
                :placeholder="$t('Groupe A')"
            /><Button type="submit">{{ $t('Créer') }}</Button>
        </form>
    </EmptyState>

    <template v-else>
        <div class="mb-5 flex flex-wrap items-center gap-3">
            <Input
                v-model="search"
                type="search"
                class="max-w-64"
                :placeholder="$t('Chercher un apprenant')"
                :aria-label="$t('Chercher un apprenant')"
            />
            <NativeSelect v-model="group" class="w-48" :aria-label="$t('Groupe')">
                <option value="">{{ $t('Tous mes groupes') }}</option>
                <option v-for="item in groups" :key="item.id" :value="item.id">
                    {{ item.name }} ({{ item.enrollments_count }})
                </option>
            </NativeSelect>
            <Dialog v-model:open="isAnnouncing">
                <DialogTrigger as-child
                    ><Button variant="outline" class="ms-auto"><Megaphone />{{ $t('Annoncer') }}</Button></DialogTrigger
                >
                <DialogContent>
                    <form class="grid gap-5" @submit.prevent="announce">
                        <DialogHeader>
                            <DialogTitle>{{ $t('Faire une annonce') }}</DialogTitle>
                            <DialogDescription>{{
                                $t("Elle s'affiche sur l'accueil des apprenants, qui sont aussi prévenus.")
                            }}</DialogDescription>
                        </DialogHeader>
                        <Field :label="$t('Pour')" for="target" :error="announcing.errors.group_id"
                            ><NativeSelect id="target" v-model="announcing.group_id"
                                ><option v-if="can_reach_all" :value="null">{{ $t('Tout le cours') }}</option>
                                <option v-for="item in groups" :key="item.id" :value="item.id">
                                    {{ item.name }}
                                </option></NativeSelect
                            ></Field
                        >
                        <Field :label="$t('Titre')" for="announcement-title" :error="announcing.errors.title"
                            ><Input id="announcement-title" v-model="announcing.title" required maxlength="150"
                        /></Field>
                        <Field :label="$t('Texte')" for="announcement-body" :error="announcing.errors.body"
                            ><Textarea
                                id="announcement-body"
                                v-model="announcing.body"
                                required
                                maxlength="3000"
                                class="min-h-32"
                        /></Field>
                        <DialogFooter
                            ><Button type="submit" :disabled="announcing.processing">{{
                                $t("Publier l'annonce")
                            }}</Button></DialogFooter
                        >
                    </form>
                </DialogContent>
            </Dialog>
            <Dialog v-model:open="isAdding">
                <DialogTrigger as-child
                    ><Button><UserPlus />{{ $t('Inscrire') }}</Button></DialogTrigger
                >
                <DialogContent class="max-h-[90svh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{{ $t('Inscrire des apprenants') }}</DialogTitle>
                        <DialogDescription v-if="seats_left !== null">{{
                            $tn(seats_left, ':count place restante', ':count places restantes')
                        }}</DialogDescription>
                        <DialogDescription v-else>{{ $t('Un par un, ou toute une liste.') }}</DialogDescription>
                    </DialogHeader>
                    <form
                        class="grid gap-4"
                        @submit.prevent="
                            adding.submit(teach.learners.store(slug), {
                                ...keep,
                                onSuccess: () => adding.reset('email'),
                            })
                        "
                    >
                        <Field :label="$t('Adresse e-mail')" for="email" :error="adding.errors.email"
                            ><Input id="email" v-model="adding.email" type="email" required dir="ltr"
                        /></Field>
                        <div class="flex items-end gap-3">
                            <Field :label="$t('Groupe')" for="add-group" class="flex-1" :error="adding.errors.group_id"
                                ><NativeSelect id="add-group" v-model="adding.group_id"
                                    ><option v-for="item in groups" :key="item.id" :value="item.id">
                                        {{ item.name }}
                                    </option></NativeSelect
                                ></Field
                            >
                            <Button type="submit" :disabled="adding.processing">{{ $t('Inscrire') }}</Button>
                        </div>
                    </form>
                    <form class="grid gap-4 border-t pt-5" @submit.prevent="runImport">
                        <Field
                            :label="$t('Fichier CSV')"
                            for="csv"
                            :hint="
                                $t('Colonnes : nom, email, matricule (facultatif). Les comptes manquants sont créés.')
                            "
                            :error="importing.errors.file"
                        >
                            <input
                                id="csv"
                                type="file"
                                accept=".csv,.txt"
                                required
                                class="w-full rounded-md border border-input text-sm file:me-3 file:border-0 file:bg-tint file:px-3 file:py-2"
                                @change="importing.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                            />
                        </Field>
                        <Button
                            type="submit"
                            variant="outline"
                            class="justify-self-start"
                            :disabled="importing.processing || !importing.file"
                            ><FileUp />{{ $t('Importer la liste') }}</Button
                        >
                        <div v-if="report" class="bg-tint px-4 py-3 text-sm" role="status">
                            <p>
                                {{
                                    $t(":enrolled inscrits, :waitlisted en liste d'attente, :created comptes créés.", {
                                        enrolled: report.enrolled,
                                        waitlisted: report.waitlisted,
                                        created: report.created,
                                    })
                                }}
                            </p>
                            <ul v-if="report.errors.length" class="mt-1 text-pen-red">
                                <li v-for="error in report.errors" :key="error">{{ error }}</li>
                            </ul>
                        </div>
                    </form>
                    <DialogFooter
                        ><Button type="button" variant="ghost" @click="isAdding = false">{{
                            $t('Fermer')
                        }}</Button></DialogFooter
                    >
                </DialogContent>
            </Dialog>
        </div>

        <div class="relative overflow-x-auto">
            <table class="w-full min-w-2xl">
                <thead class="border-b border-rule-strong text-sm text-ink-soft">
                    <tr>
                        <th class="py-2 text-start font-medium">{{ $t('Nom') }}</th>
                        <th class="py-2 text-start font-medium">{{ $t('Groupe') }}</th>
                        <th class="w-52 py-2 text-start font-medium">{{ $t('Progression') }}</th>
                        <th class="py-2 text-start font-medium">{{ $t('Dernière activité') }}</th>
                        <th><span class="sr-only">{{ $t('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="learner in shown" :key="learner.id" class="border-b">
                        <td class="py-2.5 pe-4">
                            <span class="block font-medium">{{ learner.name }}</span
                            ><span class="block text-sm text-ink-soft" dir="ltr">{{ learner.email }}</span>
                        </td>
                        <td class="py-2.5 pe-4">{{ learner.group.name }}</td>
                        <td class="py-2.5 pe-6">
                            <StatusTag v-if="learner.status === 'waitlisted'" tone="amber">{{
                                $t("Liste d'attente")
                            }}</StatusTag>
                            <span v-else class="flex items-center gap-2"
                                ><Progress
                                    :value="learner.percent"
                                    :tone="learner.percent === 100 ? 'green' : 'blue'"
                                /><span class="w-11 shrink-0 text-end text-sm text-ink-soft tabular"
                                    >{{ learner.percent }} %</span
                                ></span
                            >
                        </td>
                        <td class="py-2.5 pe-4 text-sm text-ink-soft">
                            {{ formatRelative(learner.last_activity_at) }}
                        </td>
                        <td class="py-2.5 text-end">
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child
                                    ><Button
                                        variant="ghost"
                                        size="icon-sm"
                                        :aria-label="$t('Actions pour :name', { name: learner.name })"
                                        ><EllipsisVertical /></Button
                                ></DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        @select="router.visit(messages.index.url({ query: { to: learner.user_id } }))"
                                        ><Mail />{{ $t('Écrire un message') }}</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        @select="router.post(teach.learners.nudge.url(params(learner)), {}, keep)"
                                        ><BellRing />{{ $t('Envoyer un rappel') }}</DropdownMenuItem
                                    >
                                    <template v-if="groups.length > 1">
                                        <DropdownMenuSeparator /><DropdownMenuLabel
                                            class="text-xs font-normal text-ink-soft"
                                            >{{ $t('Déplacer vers') }}</DropdownMenuLabel
                                        >
                                        <DropdownMenuItem
                                            v-for="item in groups.filter((entry) => entry.id !== learner.group.id)"
                                            :key="item.id"
                                            @select="
                                                router.put(
                                                    teach.learners.move.url(params(learner)),
                                                    { group_id: item.id },
                                                    keep,
                                                )
                                            "
                                            >{{ item.name }}</DropdownMenuItem
                                        >
                                    </template>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        class="text-pen-red"
                                        @select="router.delete(teach.learners.destroy.url(params(learner)), keep)"
                                        ><Trash2 />{{ $t('Désinscrire') }}</DropdownMenuItem
                                    >
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-if="shown.length === 0" class="py-6 text-ink-soft">{{ $t('Aucun apprenant ne correspond.') }}</p>
        </div>

        <div class="mt-14 grid grid-cols-1 gap-x-12 gap-y-12 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <section>
                <SectionTitle
                    :title="$t('Codes d\'accès')"
                    :description="$t('À donner en classe : l\'apprenant le saisit dans « Mes cours ».')"
                />
                <ul class="border-t border-rule-strong">
                    <li
                        v-for="code in codes"
                        :key="code.id"
                        class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b py-3"
                        :class="{ 'opacity-60': !code.is_usable }"
                    >
                        <button
                            type="button"
                            class="font-mono text-lg font-semibold tracking-wider"
                            dir="ltr"
                            :aria-label="$t('Copier le code :code', { code: code.code })"
                            @click="copy(code.code)"
                        >
                            {{ code.code }} <Copy class="inline size-4 text-ink-soft" />
                        </button>
                        <span class="min-w-0 flex-1 text-sm text-ink-soft">{{
                            $join(
                                code.group,
                                code.quota
                                    ? $t(':used sur :quota utilisés', { used: code.used_count, quota: code.quota })
                                    : $tn(code.used_count, ':count utilisation', ':count utilisations'),
                                code.expires_at && $t("jusqu'au :date", { date: formatDate(code.expires_at) }),
                            )
                        }}</span>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="$t('Supprimer le code')"
                            @click="router.delete(teach.codes.destroy.url({ course: slug, code: code.id }), keep)"
                            ><Trash2
                        /></Button>
                    </li>
                </ul>
                <form
                    class="mt-4 flex flex-wrap items-end gap-3"
                    @submit.prevent="newCode.submit(teach.codes.store(slug), keep)"
                >
                    <Field :label="$t('Groupe')" for="code-group"
                        ><NativeSelect id="code-group" v-model="newCode.group_id" class="w-40"
                            ><option v-for="item in groups" :key="item.id" :value="item.id">
                                {{ item.name }}
                            </option></NativeSelect
                        ></Field
                    >
                    <Field :label="$t('Quota')" for="quota"
                        ><Input
                            id="quota"
                            :model-value="newCode.quota ?? ''"
                            type="number"
                            min="1"
                            class="w-24"
                            @update:model-value="newCode.quota = $event === '' ? null : Number($event)"
                    /></Field>
                    <Field :label="$t('Expire le')" for="expires" :error="newCode.errors.expires_at"
                        ><Input id="expires" v-model="newCode.expires_at" type="date" class="w-40"
                    /></Field>
                    <Button type="submit" variant="outline" :disabled="newCode.processing">{{
                        $t('Créer un code')
                    }}</Button>
                </form>
            </section>
            <div class="space-y-12">
                <section v-if="announcements.length">
                    <SectionTitle :title="$t('Mes annonces')" />
                    <ul class="border-t border-rule-strong">
                        <li v-for="item in announcements" :key="item.id" class="flex items-center gap-3 border-b py-3">
                            <span class="min-w-0 flex-1"
                                ><span class="block truncate font-medium">{{ item.title }}</span
                                ><span class="block text-sm text-ink-soft">{{
                                    $join(item.group ?? $t('Tout le cours'), formatRelative(item.created_at))
                                }}</span></span
                            >
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="$t('Retirer l\'annonce « :title »', { title: item.title })"
                                @click="
                                    router.delete(
                                        teach.announcements.destroy.url({ course: slug, announcement: item.id }),
                                        keep,
                                    )
                                "
                                ><Trash2
                            /></Button>
                        </li>
                    </ul>
                </section>
                <section>
                    <SectionTitle :title="$t('Mes groupes')" />
                    <ul class="border-t border-rule-strong">
                        <li v-for="item in groups" :key="item.id" class="flex justify-between border-b py-3">
                            <span class="font-medium">{{ item.name }}</span
                            ><span class="text-sm text-ink-soft">{{
                                $tn(item.enrollments_count, ':count inscrit', ':count inscrits')
                            }}</span>
                        </li>
                    </ul>
                    <form
                        class="mt-4"
                        @submit.prevent="
                            newGroup.submit(teach.groups.store(slug), { ...keep, onSuccess: () => newGroup.reset() })
                        "
                    >
                        <Field :label="$t('Nouveau groupe')" for="group-name" :error="newGroup.errors.name"
                            ><div class="flex gap-2">
                                <Input id="group-name" v-model="newGroup.name" required maxlength="100" /><Button
                                    type="submit"
                                    variant="outline"
                                    :disabled="newGroup.processing"
                                    >{{ $t('Créer') }}</Button
                                >
                            </div></Field
                        >
                    </form>
                </section>
            </div>
        </div>
    </template>
</template>
