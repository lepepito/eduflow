<script setup lang="ts">
import { Shuffle } from '@lucide/vue';
import { ref, watch } from 'vue';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { NativeSelect } from '@/components/ui/native-select';
import type { Person } from '@/live/types';

/** Répartition des présents en sous-groupes : au hasard d'abord, puis ajustée à la main. */
const props = defineProps<{ people: Person[] }>();
const emit = defineEmits<{ split: [breakouts: Record<string, number>] }>();
const isOpen = defineModel<boolean>('open', { required: true });
const count = ref(2);
const rooms = ref<Record<number, number>>({});

function shuffle() {
    const order = props.people
        .map((person) => ({ id: person.id, rank: Math.random() }))
        .sort((a, b) => a.rank - b.rank);
    rooms.value = Object.fromEntries(order.map((person, index) => [person.id, (index % count.value) + 1]));
}

watch([isOpen, count], () => isOpen.value && shuffle());

const split = () => {
    emit('split', rooms.value);
    isOpen.value = false;
};
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogContent class="max-h-[90svh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>{{ $t('Former des sous-groupes') }}</DialogTitle>
                <DialogDescription>{{
                    $t("Chaque salle a son tableau et sa discussion. Vous passez de l'une à l'autre.")
                }}</DialogDescription>
            </DialogHeader>
            <p v-if="people.length < 2" class="text-ink-soft">
                {{ $t('Il faut au moins deux apprenants en classe.') }}
            </p>
            <template v-else>
                <div class="flex items-end gap-3">
                    <Field :label="$t('Nombre de salles')" for="rooms"
                        ><NativeSelect id="rooms" v-model="count" class="w-28"
                            ><option v-for="n in Math.min(12, people.length) - 1" :key="n" :value="n + 1">
                                {{ n + 1 }}
                            </option></NativeSelect
                        ></Field
                    >
                    <Button type="button" variant="outline" @click="shuffle"><Shuffle />{{ $t('Mélanger') }}</Button>
                </div>
                <ul class="border-t">
                    <li
                        v-for="person in people"
                        :key="person.id"
                        class="flex items-center justify-between gap-4 border-b py-2"
                    >
                        <span>{{ person.name }}</span>
                        <NativeSelect
                            v-model="rooms[person.id]"
                            class="w-32"
                            :aria-label="$t('Salle de :name', { name: person.name })"
                            ><option v-for="n in count" :key="n" :value="n">
                                {{ $t('Salle :n', { n }) }}
                            </option></NativeSelect
                        >
                    </li>
                </ul>
                <DialogFooter><Button @click="split">{{ $t('Ouvrir les salles') }}</Button></DialogFooter>
            </template>
        </DialogContent>
    </Dialog>
</template>
