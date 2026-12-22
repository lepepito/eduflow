<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import teach from '@/routes/teach';

/** Titre, chapitres et sous-titres d'une vidéo (B4). */
const props = defineProps<{ media: { id: number; title: string; chapters: string; captions: string | null } }>();
const form = useForm({ title: props.media.title, chapters: props.media.chapters, captions: props.media.captions });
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
</script>

<template>
    <form class="grid gap-5" @submit.prevent="form.submit(teach.media.update(media.id), { preserveScroll: true })">
        <Field :label="$t('Titre de la vidéo')" for="media-title" :error="form.errors.title"
            ><Input id="media-title" v-model="form.title" required maxlength="200"
        /></Field>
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
        <Button
            type="submit"
            variant="outline"
            class="justify-self-start"
            :disabled="form.processing || !form.isDirty"
            >{{ $t('Enregistrer la vidéo') }}</Button
        >
    </form>
</template>
