<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { http } from '@/lib/http';
import messages from '@/routes/messages';

export type Contact = { id: number; name: string; role: string };

/** À qui écrire : seulement les personnes avec qui on partage un cours, et les responsables (D5). */
const isOpen = defineModel<boolean>('open', { required: true });
const search = ref('');
const found = ref<Contact[] | null>(null);
let timer = 0;
let last = 0;

async function load() {
    const turn = ++last;
    const contacts = await http<Contact[]>('GET', messages.contacts.url({ query: { q: search.value } }));

    // Une réponse lente ne remplace pas une recherche plus récente.
    if (turn === last) {
        found.value = contacts;
    }
}

watch(isOpen, (value) => value && void load());
watch(search, () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(load, 200);
});

const write = (contact: Contact) => {
    isOpen.value = false;
    router.visit(messages.index.url({ query: { to: contact.id } }));
};
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ $t('Nouveau message') }}</DialogTitle>
                <DialogDescription>{{
                    $t('Vous pouvez écrire aux personnes de vos cours et aux responsables.')
                }}</DialogDescription>
            </DialogHeader>
            <Input
                v-model="search"
                type="search"
                :aria-label="$t('Chercher une personne')"
                :placeholder="$t('Chercher une personne')"
            />
            <ul class="-mx-2 max-h-80 overflow-y-auto">
                <li v-for="contact in found" :key="contact.id">
                    <button
                        type="button"
                        class="flex w-full items-baseline justify-between gap-4 rounded-md px-2 py-2 text-start hover:bg-tint"
                        @click="write(contact)"
                    >
                        <span class="font-medium">{{ contact.name }}</span
                        ><span class="shrink-0 text-sm text-ink-soft">{{ $t(contact.role) }}</span>
                    </button>
                </li>
                <li v-if="found === null" class="px-2 py-2 text-ink-soft">{{ $t('Chargement…') }}</li>
                <li v-else-if="found.length === 0" class="px-2 py-2 text-ink-soft">
                    {{ $t('Personne ne correspond.') }}
                </li>
            </ul>
        </DialogContent>
    </Dialog>
</template>
