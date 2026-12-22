<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarPlus, ClipboardCheck, Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import ConfirmButton from '@/components/ConfirmButton.vue';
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
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatDuration, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { LiveSummary } from '@/live/types';
import live from '@/routes/live';
import teach from '@/routes/teach';

type Session = LiveSummary & {
    description: string | null;
    group_id: number | null;
    attendances: number;
    is_mine: boolean;
};
const props = defineProps<{ course: CourseHeader; groups: { id: number; name: string }[]; sessions: Session[] }>();

const sections = computed(() => [
    { title: t('En cours'), items: props.sessions.filter((item) => item.state === 'live') },
    { title: t('À venir'), items: props.sessions.filter((item) => item.state === 'scheduled').reverse() },
    { title: t('Terminées'), items: props.sessions.filter((item) => ['ended', 'missed'].includes(item.state)) },
]);

const editing = ref<Session | 'new' | null>(null);
const form = useForm({
    title: '',
    description: '',
    starts_at: '',
    duration_min: 60,
    group_id: null as number | null,
    is_recorded: false,
});

function edit(session: Session | 'new') {
    const next = new Date(Math.ceil((Date.now() + 5 * 60000) / 900000) * 900000).toISOString();
    form.clearErrors();
    form.title = session === 'new' ? '' : session.title;
    form.description = session === 'new' ? '' : (session.description ?? '');
    form.starts_at = toLocalInput(session === 'new' ? next : session.starts_at);
    form.duration_min = session === 'new' ? 60 : session.duration_min;
    form.group_id =
        session === 'new' ? (props.course.is_mine ? null : (props.groups[0]?.id ?? null)) : session.group_id;
    form.is_recorded = session === 'new' ? false : session.is_recorded;
    editing.value = session;
}

const save = () =>
    form
        .transform((data) => ({ ...data, starts_at: new Date(data.starts_at).toISOString() }))
        .submit(
            editing.value === 'new'
                ? teach.live.store(props.course.slug)
                : teach.live.update((editing.value as Session).id),
            { preserveScroll: true, onSuccess: () => (editing.value = null) },
        );

async function copyLink(session: Session) {
    await navigator.clipboard.writeText(new URL(live.show.url(session.id), window.location.origin).href);
    toast.success(t('Lien copié'));
}
</script>

<template>
    <Head :title="$t('Classes en direct : :course', { course: course.title })" />
    <CourseShell :course="course">
        <template #actions
            ><Button @click="edit('new')"><CalendarPlus />{{ $t('Planifier une classe') }}</Button></template
        >
    </CourseShell>

    <EmptyState
        v-if="sessions.length === 0"
        :title="$t('Aucune classe en direct')"
        :body="$t('Planifiez-en une : les apprenants reçoivent le lien, et un rappel un quart d\'heure avant.')"
    />
    <template v-for="section in sections" v-else :key="section.title">
        <section v-if="section.items.length" class="mb-12">
            <SectionTitle :title="section.title" />
            <ul class="border-t border-rule-strong">
                <li
                    v-for="session in section.items"
                    :key="session.id"
                    class="flex flex-wrap items-center gap-x-6 gap-y-3 border-b py-4"
                >
                    <div class="min-w-0 flex-1 basis-64">
                        <p class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{ session.title }}</span>
                            <StatusTag v-if="session.state === 'live'" tone="red">{{ $t('En direct') }}</StatusTag>
                            <StatusTag v-if="session.state === 'missed'">{{ $t('Jamais ouverte') }}</StatusTag>
                            <StatusTag v-if="session.has_recording" tone="green">{{ $t('Rediffusion') }}</StatusTag>
                        </p>
                        <p class="text-sm text-ink-soft">
                            {{
                                $join(
                                    formatDateTime(session.starts_at),
                                    formatDuration(session.duration_min),
                                    session.group ?? $t('Tous les groupes'),
                                    session.host,
                                )
                            }}
                        </p>
                    </div>
                    <span v-if="session.opened_at" class="text-sm text-ink-soft">{{
                        $tn(session.attendances, ':count personne venue', ':count personnes venues')
                    }}</span>
                    <span v-if="session.is_mine" class="flex flex-wrap items-center gap-2">
                        <template v-if="session.state === 'scheduled'">
                            <Button variant="ghost" size="sm" @click="copyLink(session)">{{
                                $t('Copier le lien')
                            }}</Button>
                            <Button variant="ghost" size="icon-sm" :aria-label="$t('Modifier')" @click="edit(session)"
                                ><Pencil
                            /></Button>
                            <ConfirmButton
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="$t('Annuler la classe')"
                                :title="$t('Annuler cette classe ?')"
                                :description="$t('Les apprenants sont prévenus.')"
                                :action="$t('Annuler la classe')"
                                @confirm="router.delete(teach.live.destroy.url(session.id), { preserveScroll: true })"
                                ><Trash2
                            /></ConfirmButton>
                        </template>
                        <Button v-if="session.opened_at" variant="outline" size="sm" as-child
                            ><Link :href="teach.live.attendance(session.id)"
                                ><ClipboardCheck />{{ $t('Présences') }}</Link
                            ></Button
                        >
                        <Button v-if="['scheduled', 'live'].includes(session.state)" size="sm" as-child
                            ><Link :href="live.show(session.id)">{{
                                session.state === 'live' ? $t('Rejoindre') : $t('Entrer')
                            }}</Link></Button
                        >
                        <Button v-else-if="session.has_recording" variant="outline" size="sm" as-child
                            ><Link :href="live.show(session.id)">{{ $t('Revoir') }}</Link></Button
                        >
                    </span>
                </li>
            </ul>
        </section>
    </template>

    <Dialog :open="editing !== null" @update:open="editing = null">
        <DialogContent class="max-h-[92svh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>{{
                    editing === 'new' ? $t('Planifier une classe') : $t('Modifier la classe')
                }}</DialogTitle>
                <DialogDescription>{{ $t("Le lien reste le même, même si vous changez l'heure.") }}</DialogDescription>
            </DialogHeader>
            <form class="grid gap-5" @submit.prevent="save">
                <Field :label="$t('Titre')" for="title" :error="form.errors.title"
                    ><Input id="title" v-model="form.title" v-focus required maxlength="200"
                /></Field>
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-[minmax(0,1fr)_8rem]">
                    <Field :label="$t('Début')" for="starts" :error="form.errors.starts_at"
                        ><Input id="starts" v-model="form.starts_at" type="datetime-local" required
                    /></Field>
                    <Field :label="$t('Durée (minutes)')" for="duration" :error="form.errors.duration_min"
                        ><Input
                            id="duration"
                            v-model.number="form.duration_min"
                            type="number"
                            min="5"
                            max="480"
                            required
                    /></Field>
                </div>
                <Field :label="$t('Groupe')" for="group" :error="form.errors.group_id">
                    <NativeSelect id="group" v-model="form.group_id">
                        <option v-if="course.is_mine" :value="null">{{ $t('Tous les groupes') }}</option>
                        <option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }}</option>
                    </NativeSelect>
                </Field>
                <Field :label="$t('Description')" for="description" :error="form.errors.description"
                    ><Textarea id="description" v-model="form.description" maxlength="2000"
                /></Field>
                <label class="flex items-start gap-3">
                    <Switch v-model="form.is_recorded" class="mt-0.5" />
                    <span
                        >{{ $t('Prévoir un enregistrement') }}
                        <span class="block text-sm text-ink-soft">{{
                            $t(
                                'Chaque apprenant donne son accord en entrant. La rediffusion apparaît ensuite dans le cours.',
                            )
                        }}</span></span
                    >
                </label>
                <DialogFooter
                    ><Button type="submit" :disabled="form.processing">{{
                        editing === 'new' ? $t('Planifier') : $t('Enregistrer')
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
