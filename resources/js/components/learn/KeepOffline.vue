<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CloudCheck, CloudDownload } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { areKept, canKeepOffline, isOnline, keepPages } from '@/lib/offline';
import learn from '@/routes/learn';
import type { OutlineModule } from '@/types';

/** Garde les leçons écrites d'un cours sur l'appareil, pour les lire sans réseau. */
const props = defineProps<{ course: string; modules: OutlineModule[] }>();

const paths = computed(() => [
    learn.courses.show.url(props.course),
    ...props.modules
        .flatMap((module) => module.lessons)
        .filter((lesson) => lesson.type === 'text' && lesson.unlocked)
        .map((lesson) => learn.lessons.show.url({ course: props.course, key: lesson.key })),
]);
const lessons = computed(() => paths.value.length - 1);
const isKept = ref(false);
const done = ref<number | null>(null);
onMounted(async () => (isKept.value = canKeepOffline && (await areKept(paths.value))));

async function keep() {
    done.value = 0;

    try {
        // La page de lecture elle-même, si aucune leçon n'a encore été ouverte ici.
        await Promise.all([import('@/pages/learn/Lesson.vue'), import('@/components/editor/RichText.vue')]);
        await keepPages(paths.value, usePage().version, (count) => (done.value = count));
        isKept.value = true;
    } catch {
        toast.error(t('Le téléchargement a été interrompu. Réessayez avec une meilleure connexion.'));
    } finally {
        done.value = null;
    }
}
</script>

<template>
    <template v-if="canKeepOffline && lessons > 0">
        <p v-if="isKept" class="inline-flex items-center gap-2 px-2 text-sm text-pen-green" role="status">
            <CloudCheck class="size-4" aria-hidden="true" />{{
                $tn(lessons, ':count leçon lisible hors ligne', ':count leçons lisibles hors ligne')
            }}
        </p>
        <Button v-else variant="outline" :disabled="done !== null || !isOnline" @click="keep"
            ><CloudDownload />{{
                done === null
                    ? $t('Garder hors ligne')
                    : $t(':done sur :total', { done: Math.max(0, done - 1), total: lessons })
            }}</Button
        >
    </template>
</template>
