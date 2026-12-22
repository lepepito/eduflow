<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CalendarPlus, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTitle from '@/components/SectionTitle.vue';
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
import { formatDateTime, formatDuration, formatTime, toLocalInput } from '@/lib/format';
import manage from '@/routes/manage';
import proctor from '@/routes/proctor';

type Room = { id: number | null; name: string; capacity: number; proctor_id: number | null; proctor?: string | null };
type Exam = {
    id: number;
    title: string;
    opens_at: string | null;
    closes_at: string | null;
    duration_min: number;
    secure_mode: boolean;
    attempts_count: number;
    window: 'unscheduled' | 'upcoming' | 'open' | 'closed';
    course: { title: string; cover: string };
    learners: number;
    rooms: Room[];
};
const props = defineProps<{ exams: Exam[]; proctors: { id: number; name: string }[] }>();

const groups = computed(() =>
    [
        { title: 'À planifier', items: props.exams.filter((exam) => exam.window === 'unscheduled') },
        { title: 'En cours', items: props.exams.filter((exam) => exam.window === 'open') },
        { title: 'À venir', items: props.exams.filter((exam) => exam.window === 'upcoming').reverse() },
        { title: 'Terminés', items: props.exams.filter((exam) => exam.window === 'closed') },
    ].filter((group) => group.items.length > 0),
);

const editing = ref<Exam | null>(null);
const form = useForm<{ opens_at: string; closes_at: string; rooms: Room[] }>({
    opens_at: '',
    closes_at: '',
    rooms: [],
});
const seats = computed(() => form.rooms.reduce((sum, room) => sum + (Number(room.capacity) || 0), 0));

function open(exam: Exam) {
    editing.value = exam;
    form.clearErrors();
    form.opens_at = toLocalInput(exam.opens_at);
    form.closes_at = toLocalInput(exam.closes_at);
    form.rooms = exam.rooms.length
        ? exam.rooms.map((room) => ({ ...room }))
        : [{ id: null, name: '', capacity: 30, proctor_id: null }];
}

/** Fenêtre proposée : la durée de l'épreuve, plus une demi-heure pour les retards et le temps majoré. */
function suggestEnd() {
    if (form.opens_at && editing.value) {
        form.closes_at = toLocalInput(
            new Date(new Date(form.opens_at).getTime() + (editing.value.duration_min + 30) * 60000).toISOString(),
        );
    }
}

const save = () =>
    form
        .transform((data) => ({
            ...data,
            opens_at: new Date(data.opens_at).toISOString(),
            closes_at: new Date(data.closes_at).toISOString(),
        }))
        .submit(manage.exams.schedule(editing.value!.id), {
            preserveScroll: true,
            onSuccess: () => (editing.value = null),
        });
const roomErrors = computed(() =>
    Object.entries(form.errors as Record<string, string>)
        .filter(([key]) => key.startsWith('rooms'))
        .map(([, message]) => message),
);
</script>

<template>
    <Head :title="$t('Examens')" />
    <PageHeader
        :title="$t('Examens')"
        :description="$t('Les formateurs préparent les sujets. Vous fixez la date, les salles et les surveillants.')"
    />
    <EmptyState
        v-if="groups.length === 0"
        :title="$t('Aucun examen prêt')"
        :body="$t('Un examen apparaît ici quand son formateur le déclare prêt.')"
    />

    <section v-for="group in groups" :key="group.title" class="mb-12">
        <SectionTitle :title="$t(group.title)" />
        <ul class="border-t border-rule-strong">
            <li
                v-for="exam in group.items"
                :key="exam.id"
                class="flex flex-wrap items-center gap-x-5 gap-y-3 border-b py-4"
            >
                <CourseCover :title="exam.course.title" :cover="exam.course.cover" size="sm" />
                <div class="min-w-0 flex-1 basis-60">
                    <p class="font-medium">{{ exam.title }}</p>
                    <p class="text-sm text-ink-soft">
                        {{
                            $join(
                                exam.course.title,
                                formatDuration(exam.duration_min),
                                $tn(exam.learners, ':count inscrit', ':count inscrits'),
                            )
                        }}
                    </p>
                </div>
                <div v-if="exam.opens_at" class="text-sm">
                    <p class="font-medium">{{ formatDateTime(exam.opens_at) }} – {{ formatTime(exam.closes_at!) }}</p>
                    <p class="text-ink-soft">
                        <template v-for="(room, index) in exam.rooms" :key="room.name"
                            ><template v-if="index">, </template
                            ><Link
                                v-if="exam.window !== 'upcoming'"
                                :href="proctor.rooms.show(room.id!)"
                                class="underline underline-offset-4 hover:text-pen-blue"
                                >{{ room.name }}</Link
                            ><template v-else>{{ room.name }}</template></template
                        >
                    </p>
                </div>
                <Button
                    v-if="exam.attempts_count === 0"
                    :variant="exam.opens_at ? 'outline' : 'default'"
                    @click="open(exam)"
                    ><CalendarPlus />{{ exam.opens_at ? $t('Modifier') : $t('Planifier') }}</Button
                >
                <span v-else class="text-sm text-ink-soft">{{
                    $tn(exam.attempts_count, ':count copie', ':count copies')
                }}</span>
            </li>
        </ul>
    </section>

    <Dialog :open="editing !== null" @update:open="editing = null">
        <DialogContent class="max-h-[92svh] overflow-y-auto sm:max-w-3xl">
            <form v-if="editing" class="grid gap-6" @submit.prevent="save">
                <DialogHeader
                    ><DialogTitle>{{ editing.title }}</DialogTitle
                    ><DialogDescription>{{
                        $t(
                            'Durée : :time. Chaque candidat a ce temps à partir du moment où il commence, dans la limite de la fermeture.',
                            { time: formatDuration(editing.duration_min) },
                        )
                    }}</DialogDescription></DialogHeader
                >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <Field :label="$t('Ouverture')" for="opens" :error="form.errors.opens_at"
                        ><Input id="opens" v-model="form.opens_at" type="datetime-local" required @change="suggestEnd"
                    /></Field>
                    <Field :label="$t('Fermeture')" for="closes" :error="form.errors.closes_at"
                        ><Input id="closes" v-model="form.closes_at" type="datetime-local" required
                    /></Field>
                </div>
                <fieldset>
                    <legend class="mb-2 font-bold">{{ $t('Salles') }}</legend>
                    <div
                        v-for="(room, index) in form.rooms"
                        :key="index"
                        class="mb-3 flex flex-wrap items-center gap-2"
                    >
                        <Input
                            v-model="room.name"
                            required
                            maxlength="100"
                            class="min-w-36 flex-1"
                            :placeholder="$t('Nom de la salle')"
                            :aria-label="$t('Nom de la salle')"
                        />
                        <label class="flex items-center gap-2 text-sm"
                            ><Input v-model.number="room.capacity" type="number" min="1" class="w-20" />{{
                                $t('places')
                            }}</label
                        >
                        <NativeSelect v-model="room.proctor_id" required class="w-52" :aria-label="$t('Surveillant')"
                            ><option :value="null" disabled>{{ $t('Surveillant') }}</option>
                            <option v-for="person in proctors" :key="person.id" :value="person.id">
                                {{ person.name }}
                            </option></NativeSelect
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :disabled="form.rooms.length === 1"
                            :aria-label="$t('Retirer la salle')"
                            @click="form.rooms.splice(index, 1)"
                            ><X
                        /></Button>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="form.rooms.push({ id: null, name: '', capacity: 30, proctor_id: null })"
                            ><Plus />{{ $t('Salle') }}</Button
                        >
                        <p
                            class="text-sm"
                            :class="seats < editing.learners ? 'font-medium text-pen-red' : 'text-ink-soft'"
                        >
                            {{ $t(':seats places pour :learners inscrits', { seats, learners: editing.learners }) }}
                        </p>
                    </div>
                    <p v-for="message in roomErrors" :key="message" class="mt-2 text-sm text-pen-red" role="alert">
                        {{ message }}
                    </p>
                </fieldset>
                <DialogFooter
                    ><Button type="submit" :disabled="form.processing">{{
                        $t("Planifier l'épreuve")
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
