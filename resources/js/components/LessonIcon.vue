<script setup lang="ts">
import { FileText, ListChecks, NotebookText, Play } from '@lucide/vue';
import { t } from '@/lib/i18n';
import type { LessonType } from '@/types';

defineProps<{ type: LessonType }>();
const icons = { text: NotebookText, video: Play, document: FileText, quiz: ListChecks };
const labels = { text: 'Leçon', video: 'Vidéo', document: 'Document', quiz: 'Quiz' };
</script>

<template>
    <component :is="icons[type]" class="size-4 shrink-0" role="img" :aria-label="t(labels[type])" />
</template>
