<script setup lang="ts">
import type { JSONContent } from '@tiptap/vue-3';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { watch } from 'vue';
import { lessonExtensions } from '@/lib/tiptap';

/** Affiche un contenu de leçon en lecture seule. */
const props = defineProps<{ content: JSONContent | null }>();

const editor = useEditor({
    content: props.content ?? '',
    editable: false,
    extensions: lessonExtensions(),
    editorProps: { attributes: { class: 'prose-lesson', dir: 'auto', role: 'document' } },
});
watch(
    () => props.content,
    (content) => editor.value?.commands.setContent(content ?? ''),
);
</script>

<template>
    <EditorContent :editor="editor" />
</template>
