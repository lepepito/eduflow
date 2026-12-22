<script setup lang="ts">
import {
    Bold,
    Code,
    Heading2,
    Heading3,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListOrdered,
    Quote,
    Radical,
    Redo2,
    SquareCode,
    TvMinimalPlay,
    Undo2,
} from '@lucide/vue';
import Placeholder from '@tiptap/extension-placeholder';
import type { Editor, JSONContent } from '@tiptap/vue-3';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import katex from 'katex';
import { computed, onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';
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
import { http } from '@/lib/http';
import { t } from '@/lib/i18n';
import { lessonExtensions } from '@/lib/tiptap';
import teach from '@/routes/teach';

/** Éditeur de leçon : titres, listes, code, images, formules et vidéos YouTube (B1). */
const props = defineProps<{ content: JSONContent | null; placeholder?: string }>();
const emit = defineEmits<{ change: [content: JSONContent] }>();

const editor = useEditor({
    content: props.content ?? '',
    extensions: [
        ...lessonExtensions({ onMathClick: (latex, position, isBlock) => ask('math', latex, { position, isBlock }) }),
        Placeholder.configure({ placeholder: props.placeholder ?? t('Écrivez la leçon ici') }),
    ],
    editorProps: {
        attributes: { class: 'prose-lesson min-h-80 py-6', dir: 'auto', 'aria-label': t('Contenu de la leçon') },
    },
    onUpdate: ({ editor: instance }) => emit('change', instance.getJSON()),
});
onBeforeUnmount(() => editor.value?.destroy());

const chain = () => (editor.value as Editor).chain().focus();
const tools = computed(() => [
    [
        {
            icon: Heading2,
            label: 'Titre',
            active: ['heading', { level: 2 }],
            run: () => chain().toggleHeading({ level: 2 }).run(),
        },
        {
            icon: Heading3,
            label: 'Sous-titre',
            active: ['heading', { level: 3 }],
            run: () => chain().toggleHeading({ level: 3 }).run(),
        },
    ],
    [
        { icon: Bold, label: 'Gras', active: ['bold'], run: () => chain().toggleBold().run() },
        { icon: Italic, label: 'Italique', active: ['italic'], run: () => chain().toggleItalic().run() },
        { icon: Code, label: 'Code dans le texte', active: ['code'], run: () => chain().toggleCode().run() },
        {
            icon: Link2,
            label: 'Lien',
            active: ['link'],
            run: () => ask('link', editor.value?.getAttributes('link').href ?? ''),
        },
    ],
    [
        { icon: List, label: 'Liste', active: ['bulletList'], run: () => chain().toggleBulletList().run() },
        {
            icon: ListOrdered,
            label: 'Liste numérotée',
            active: ['orderedList'],
            run: () => chain().toggleOrderedList().run(),
        },
        { icon: Quote, label: 'Citation', active: ['blockquote'], run: () => chain().toggleBlockquote().run() },
        { icon: SquareCode, label: 'Bloc de code', active: ['codeBlock'], run: () => chain().toggleCodeBlock().run() },
    ],
    [
        { icon: Radical, label: 'Formule', active: ['blockMath'], run: () => ask('math', '') },
        { icon: ImagePlus, label: 'Image', active: ['image'], run: () => imageInput.value?.click() },
        { icon: TvMinimalPlay, label: 'Vidéo YouTube', active: ['youtube'], run: () => ask('youtube', '') },
    ],
]);

type Prompt = { kind: 'math' | 'link' | 'youtube'; value: string; target?: { position: number; isBlock: boolean } };
const prompt = ref<Prompt | null>(null);
const ask = (kind: Prompt['kind'], value: string, target?: Prompt['target']) =>
    (prompt.value = { kind, value, target });
const prompts = {
    math: { title: 'Formule', hint: 'En LaTeX, par exemple \\frac{a}{b}', placeholder: 'E = mc^2' },
    link: { title: 'Lien', hint: 'Laissez vide pour retirer le lien.', placeholder: 'https://' },
    youtube: {
        title: 'Vidéo YouTube',
        hint: "Collez l'adresse de la vidéo.",
        placeholder: 'https://www.youtube.com/watch?v=',
    },
};
const formulaPreview = computed(() =>
    prompt.value?.kind === 'math'
        ? katex.renderToString(prompt.value.value || '\\ldots', { throwOnError: false, displayMode: true })
        : '',
);

function applyPrompt() {
    const { kind, value, target } = prompt.value!;
    const text = value.trim();
    prompt.value = null;

    if (kind === 'math') {
        if (target) {
            const formula = { latex: text, pos: target.position };
            const editing = target.isBlock ? chain().updateBlockMath(formula) : chain().updateInlineMath(formula);
            editing.run();
        } else if (text) {
            chain().insertBlockMath({ latex: text }).run();
        }
    } else if (kind === 'link') {
        const range = chain().extendMarkRange('link');
        (text ? range.setLink({ href: text }) : range.unsetLink()).run();
    } else if (text && !chain().setYoutubeVideo({ src: text }).run()) {
        toast.error(t("Cette adresse n'est pas une vidéo YouTube."));
    }
}

const imageInput = ref<HTMLInputElement>();
async function insertImage(file: File | undefined) {
    if (!file) {
        return;
    }

    const body = new FormData();
    body.append('file', file);

    try {
        const { url } = await http<{ url: string }>('POST', teach.media.image.url(), body);
        chain()
            .setImage({ src: url, alt: file.name.replace(/\.[^.]+$/, '') })
            .run();
    } catch {
        toast.error(t('Image refusée. Envoyez un fichier PNG, JPG, GIF ou WebP de moins de 2 Mo.'));
    }
}
</script>

<template>
    <div class="border border-rule-strong">
        <div
            v-if="editor"
            class="sticky top-0 z-10 flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-rule-strong bg-paper px-2 py-1.5"
            role="toolbar"
            :aria-label="$t('Mise en forme')"
        >
            <div v-for="(group, index) in tools" :key="index" class="flex">
                <button
                    v-for="tool in group"
                    :key="tool.label"
                    type="button"
                    class="flex size-8 items-center justify-center rounded-sm hover:bg-tint aria-pressed:bg-pen-blue-soft aria-pressed:text-pen-blue"
                    :title="$t(tool.label)"
                    :aria-label="$t(tool.label)"
                    :aria-pressed="editor.isActive(tool.active[0] as string, (tool.active[1] as object) ?? {})"
                    @click="tool.run"
                >
                    <component :is="tool.icon" class="size-4" />
                </button>
            </div>
            <div class="ms-auto flex">
                <button
                    type="button"
                    class="flex size-8 items-center justify-center rounded-sm hover:bg-tint disabled:opacity-40"
                    :disabled="!editor.can().undo()"
                    :aria-label="$t('Annuler')"
                    @click="chain().undo().run()"
                >
                    <Undo2 class="size-4 rtl:-scale-x-100" />
                </button>
                <button
                    type="button"
                    class="flex size-8 items-center justify-center rounded-sm hover:bg-tint disabled:opacity-40"
                    :disabled="!editor.can().redo()"
                    :aria-label="$t('Rétablir')"
                    @click="chain().redo().run()"
                >
                    <Redo2 class="size-4 rtl:-scale-x-100" />
                </button>
            </div>
        </div>
        <EditorContent :editor="editor" class="px-5 sm:px-8" />
        <input
            ref="imageInput"
            type="file"
            accept="image/png,image/jpeg,image/gif,image/webp"
            class="sr-only"
            tabindex="-1"
            :aria-label="$t('Image')"
            @change="insertImage(($event.target as HTMLInputElement).files?.[0])"
        />

        <Dialog :open="prompt !== null" @update:open="prompt = null">
            <DialogContent>
                <form v-if="prompt" class="grid gap-4" @submit.prevent.stop="applyPrompt">
                    <DialogHeader>
                        <DialogTitle>{{ $t(prompts[prompt.kind].title) }}</DialogTitle>
                        <DialogDescription>{{ $t(prompts[prompt.kind].hint) }}</DialogDescription>
                    </DialogHeader>
                    <Input
                        v-model="prompt.value"
                        v-focus
                        dir="ltr"
                        :class="{ 'font-mono': prompt.kind === 'math' }"
                        :placeholder="prompts[prompt.kind].placeholder"
                        :aria-label="$t(prompts[prompt.kind].title)"
                    />
                    <!-- eslint-disable-next-line vue/no-v-html : HTML produit par KaTeX -->
                    <div
                        v-if="prompt.kind === 'math'"
                        class="overflow-x-auto bg-tint px-3 py-1"
                        dir="ltr"
                        v-html="formulaPreview"
                    />
                    <DialogFooter><Button type="submit">{{ $t('Insérer') }}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
