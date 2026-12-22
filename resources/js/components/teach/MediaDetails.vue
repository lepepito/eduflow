<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type { License } from '@/lib/licenses';
import { LICENSES, mustCredit } from '@/lib/licenses';
import teach from '@/routes/teach';

export type MediaSettings = {
    id: number;
    kind: string;
    title: string;
    chapters: string;
    captions: string | null;
    is_protected: boolean;
    license: License;
    credit: string | null;
    is_shared: boolean;
};

/** Titre, chapitres et sous-titres (B4), protection (B3), droits et partage (B5) d'une ressource. */
const props = defineProps<{ media: MediaSettings }>();
const emit = defineEmits<{ saved: [] }>();
const form = useForm({
    title: props.media.title,
    chapters: props.media.chapters,
    captions: props.media.captions,
    is_protected: props.media.is_protected,
    license: props.media.license,
    credit: props.media.credit ?? '',
    is_shared: props.media.is_shared,
});
const input = ref<HTMLInputElement>();
const readCaptions = async (file: File | undefined) => {
    if (file) {
        const text = await file.text();
        // Le format SRT ne diffère du WebVTT que par l'en-tête et la virgule des millisecondes.
        form.captions = text.trimStart().startsWith('WEBVTT')
            ? text
            : `WEBVTT\n\n${text.replace(/(\d\d:\d\d:\d\d),(\d{3})/g, '$1.$2')}`;
    }
};
const save = () =>
    form.submit(teach.media.update(props.media.id), { preserveScroll: true, onSuccess: () => emit('saved') });
</script>

<template>
    <form class="grid gap-5" @submit.prevent="save">
        <Field :label="$t('Titre')" for="media-title" :error="form.errors.title"
            ><Input id="media-title" v-model="form.title" required maxlength="200"
        /></Field>
        <template v-if="media.kind === 'video'">
            <Field
                :label="$t('Chapitres')"
                for="chapters"
                :hint="$t('Une ligne par chapitre : 1:25 Les cardinalités')"
                :error="form.errors.chapters"
                ><Textarea id="chapters" v-model="form.chapters" class="min-h-28 font-mono" dir="ltr"
            /></Field>
            <Field :label="$t('Sous-titres')" :error="form.errors.captions">
                <div class="flex items-center gap-3">
                    <Button type="button" variant="outline" size="sm" @click="input?.click()">{{
                        form.captions ? $t('Remplacer le fichier') : $t('Ajouter un fichier VTT ou SRT')
                    }}</Button>
                    <span v-if="form.captions" class="text-sm text-ink-soft">{{
                        $tn(form.captions.split('-->').length - 1, ':count sous-titre', ':count sous-titres')
                    }}</span>
                </div>
                <input
                    ref="input"
                    type="file"
                    accept=".vtt,.srt"
                    class="sr-only"
                    tabindex="-1"
                    :aria-label="$t('Sous-titres')"
                    @change="readCaptions(($event.target as HTMLInputElement).files?.[0])"
                />
            </Field>
        </template>
        <label v-else class="flex items-start justify-between gap-4">
            <span
                ><span class="block text-sm font-medium">{{ $t('Protéger ce document') }}</span
                ><span class="text-sm text-ink-soft">{{
                    $t("Il se lit dans la page, avec le nom de l'apprenant en filigrane, sans téléchargement.")
                }}</span></span
            >
            <Switch v-model="form.is_protected" class="mt-0.5" />
        </label>
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <Field :label="$t('Droits d\'auteur')" for="license" :error="form.errors.license"
                ><NativeSelect id="license" v-model="form.license"
                    ><option v-for="(label, value) in LICENSES" :key="value" :value="value">
                        {{ $t(label) }}
                    </option></NativeSelect
                ></Field
            >
            <Field
                v-if="form.license !== 'own'"
                :label="$t('Auteur et source')"
                for="credit"
                :error="form.errors.credit"
                ><Input id="credit" v-model="form.credit" maxlength="200" :required="mustCredit(form.license)"
            /></Field>
        </div>
        <label class="flex items-start justify-between gap-4">
            <span
                ><span class="block text-sm font-medium">{{ $t('Partager avec mes collègues') }}</span
                ><span class="text-sm text-ink-soft">{{
                    $t("Les formateurs de l'établissement pourront l'ajouter à leurs leçons.")
                }}</span></span
            >
            <Switch v-model="form.is_shared" class="mt-0.5" />
        </label>
        <Button
            type="submit"
            variant="outline"
            class="justify-self-start"
            :disabled="form.processing || !form.isDirty"
            >{{ $t('Enregistrer') }}</Button
        >
    </form>
</template>
