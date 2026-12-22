<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { formatRelative } from '@/lib/format';
import manage from '@/routes/manage';

defineProps<{
    announcements: {
        id: number;
        title: string;
        body: string;
        author: string;
        target: string | null;
        created_at: string;
    }[];
    courses: { id: number; title: string }[];
    programs: { id: number; title: string }[];
}>();
const form = useForm({ title: '', body: '', target: 'all' });
</script>

<template>
    <Head :title="$t('Annonces')" />
    <PageHeader :title="$t('Annonces')" />
    <div class="grid grid-cols-1 gap-x-14 gap-y-12 lg:grid-cols-2">
        <form
            class="grid content-start gap-5"
            @submit.prevent="
                form.submit(manage.announcements.store(), { preserveScroll: true, onSuccess: () => form.reset() })
            "
        >
            <Field :label="$t('Destinataires')" for="target" :error="form.errors.target">
                <NativeSelect id="target" v-model="form.target">
                    <option value="all">{{ $t("Tout l'établissement") }}</option>
                    <optgroup :label="$t('Cursus')">
                        <option v-for="program in programs" :key="program.id" :value="`program:${program.id}`">
                            {{ program.title }}
                        </option>
                    </optgroup>
                    <optgroup :label="$t('Cours')">
                        <option v-for="course in courses" :key="course.id" :value="`course:${course.id}`">
                            {{ course.title }}
                        </option>
                    </optgroup>
                </NativeSelect>
            </Field>
            <Field :label="$t('Titre')" for="title" :error="form.errors.title"
                ><Input id="title" v-model="form.title" required maxlength="150"
            /></Field>
            <Field :label="$t('Message')" for="body" :error="form.errors.body"
                ><Textarea id="body" v-model="form.body" required maxlength="3000" class="min-h-36"
            /></Field>
            <Button type="submit" class="justify-self-start" :disabled="form.processing">{{
                $t("Publier l'annonce")
            }}</Button>
        </form>
        <section>
            <SectionTitle :title="$t('Déjà publiées')" />
            <ul class="border-t border-rule-strong">
                <li
                    v-for="announcement in announcements"
                    :key="announcement.id"
                    class="flex items-start gap-3 border-b py-4"
                >
                    <div class="min-w-0 flex-1">
                        <h3 class="font-bold">{{ announcement.title }}</h3>
                        <p dir="auto" class="mt-1 whitespace-pre-line">{{ announcement.body }}</p>
                        <p class="mt-1.5 text-sm text-ink-soft">
                            {{
                                $join(
                                    announcement.target ?? $t("Tout l'établissement"),
                                    announcement.author,
                                    formatRelative(announcement.created_at),
                                )
                            }}
                        </p>
                    </div>
                    <ConfirmButton
                        :title="$t('Supprimer cette annonce ?')"
                        :action="$t('Supprimer')"
                        variant="ghost"
                        size="icon-sm"
                        @confirm="
                            router.delete(manage.announcements.destroy.url(announcement.id), { preserveScroll: true })
                        "
                        ><Trash2 /><span class="sr-only">{{ $t('Supprimer') }}</span></ConfirmButton
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
