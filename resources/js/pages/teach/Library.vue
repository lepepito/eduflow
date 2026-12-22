<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Eye, FileText, Pencil, Play, Plus, Trash2 } from '@lucide/vue';
import { computed, defineAsyncComponent, ref } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusTag from '@/components/StatusTag.vue';
import StreamVideo from '@/components/StreamVideo.vue';
import type { MediaSettings } from '@/components/teach/MediaDetails.vue';
import MediaDetails from '@/components/teach/MediaDetails.vue';
import MediaUpload from '@/components/teach/MediaUpload.vue';
import StreamingStatus from '@/components/teach/StreamingStatus.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatBytes, formatClock, formatDate } from '@/lib/format';
import { LICENSES } from '@/lib/licenses';
import teach from '@/routes/teach';

const DocumentViewer = defineAsyncComponent(() => import('@/components/DocumentViewer.vue'));

type Resource = MediaSettings & {
    size: number;
    duration_s: number | null;
    lessons_count: number;
    created_at: string;
    owner: string;
    is_mine: boolean;
    url: string;
    stream: string | null;
    watermark: string[] | null;
    streaming: 'pending' | 'ready' | 'failed' | null;
    percent: number;
    qualities: number[];
};

/** Vidéos et documents réutilisables d'un cours à l'autre, avec leurs droits d'auteur (B5). */
const props = defineProps<{ resources: Resource[] }>();
const search = ref('');
const found = computed(() => {
    const words = search.value.trim().toLowerCase();

    return props.resources.filter((item) =>
        `${item.title} ${item.owner} ${item.credit ?? ''}`.toLowerCase().includes(words),
    );
});
const open = ref<{ id: number; view: 'read' | 'edit' } | null>(null);
const selected = computed(() => props.resources.find((item) => item.id === open.value?.id));
const isAdding = ref(false);

function added(media: { id: number }) {
    isAdding.value = false;
    router.reload({ only: ['resources'], onSuccess: () => (open.value = { id: media.id, view: 'edit' }) });
}
</script>

<template>
    <Head :title="$t('Ressources')" />
    <PageHeader
        :title="$t('Ressources')"
        :description="$t('Une vidéo ou un document envoyé une fois sert dans autant de leçons que vous voulez.')"
    >
        <template #actions
            ><Button @click="isAdding = true"><Plus />{{ $t('Ajouter une ressource') }}</Button></template
        >
    </PageHeader>

    <EmptyState
        v-if="resources.length === 0"
        :title="$t('Aucune ressource')"
        :body="$t('Les vidéos et les PDF de vos leçons se retrouvent ici, avec ceux que vos collègues partagent.')"
    />
    <template v-else>
        <Input
            v-model="search"
            type="search"
            class="mb-4 max-w-sm"
            :aria-label="$t('Chercher une ressource')"
            :placeholder="$t('Chercher une ressource')"
        />
        <ul class="border-t border-rule-strong">
            <li v-for="item in found" :key="item.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b py-3">
                <component
                    :is="item.kind === 'video' ? Play : FileText"
                    class="size-5 shrink-0 text-pen-blue"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1 basis-60">
                    <p class="flex flex-wrap items-center gap-2 font-medium">
                        {{ item.title }}
                        <StatusTag v-if="item.kind === 'document' && item.is_protected" tone="amber">{{
                            $t('Protégé')
                        }}</StatusTag>
                        <StatusTag v-if="item.is_shared" tone="green">{{ $t('Partagé') }}</StatusTag>
                    </p>
                    <p class="text-sm text-ink-soft">
                        {{
                            $join(
                                item.duration_s && formatClock(item.duration_s),
                                formatBytes(item.size),
                                item.credit ?? (item.is_mine ? $t('Vous') : item.owner),
                                $t(LICENSES[item.license]),
                                formatDate(item.created_at, 'short'),
                            )
                        }}
                    </p>
                </div>
                <span class="text-sm text-ink-soft">{{
                    item.lessons_count
                        ? $tn(item.lessons_count, 'Dans :count leçon', 'Dans :count leçons')
                        : $t('Pas encore utilisée')
                }}</span>
                <span class="flex gap-1">
                    <Button
                        size="icon"
                        variant="ghost"
                        :aria-label="$t('Voir :title', { title: item.title })"
                        @click="open = { id: item.id, view: 'read' }"
                        ><Eye
                    /></Button>
                    <Button
                        v-if="item.is_mine"
                        size="icon"
                        variant="ghost"
                        :aria-label="$t('Modifier :title', { title: item.title })"
                        @click="open = { id: item.id, view: 'edit' }"
                        ><Pencil
                    /></Button>
                    <ConfirmButton
                        v-if="item.is_mine && item.lessons_count === 0"
                        size="icon"
                        variant="ghost"
                        :title="$t('Supprimer « :title » ?', { title: item.title })"
                        :description="$t('Le fichier est effacé du serveur.')"
                        :action="$t('Supprimer')"
                        @confirm="router.delete(teach.media.destroy.url(item.id), { preserveScroll: true })"
                        ><Trash2 class="text-pen-red" /><span class="sr-only">{{
                            $t('Supprimer « :title » ?', { title: item.title })
                        }}</span></ConfirmButton
                    >
                </span>
            </li>
        </ul>
        <p v-if="found.length === 0" class="py-6 text-ink-soft">{{ $t('Aucune ressource ne correspond.') }}</p>
    </template>

    <Dialog v-model:open="isAdding">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ $t('Ajouter une ressource') }}</DialogTitle>
                <DialogDescription>{{
                    $t("Une fois l'envoi terminé, indiquez les droits d'auteur et le partage.")
                }}</DialogDescription>
            </DialogHeader>
            <MediaUpload kind="any" @uploaded="added" />
        </DialogContent>
    </Dialog>
    <Dialog :open="selected !== undefined" @update:open="(value) => value || (open = null)">
        <DialogContent
            v-if="selected"
            class="max-h-[92svh] overflow-y-auto"
            :class="{ 'sm:max-w-3xl': open?.view === 'read' }"
        >
            <DialogHeader>
                <DialogTitle>{{ selected.title }}</DialogTitle>
                <DialogDescription>{{
                    $join(selected.credit ?? selected.owner, $t(LICENSES[selected.license]))
                }}</DialogDescription>
            </DialogHeader>
            <template v-if="open?.view === 'read'">
                <StreamVideo v-if="selected.kind === 'video'" :url="selected.url" :stream="selected.stream" />
                <DocumentViewer v-else :url="selected.url" :title="selected.title" :watermark="selected.watermark" />
                <StreamingStatus :media="selected" />
            </template>
            <MediaDetails v-else :key="selected.id" :media="selected" @saved="open = null" />
        </DialogContent>
    </Dialog>
</template>
