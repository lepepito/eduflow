<script setup lang="ts">
import type { ButtonVariants } from '@/components/ui/button';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

/** Bouton d'une action difficile à défaire : demande confirmation avant de l'exécuter. */
defineOptions({ inheritAttrs: false });
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        action: string;
        variant?: ButtonVariants['variant'];
        size?: ButtonVariants['size'];
        destructive?: boolean;
    }>(),
    {
        variant: 'outline',
        size: 'default',
        destructive: true,
        description: undefined,
    },
);
const emit = defineEmits<{ confirm: [] }>();
const isOpen = ref(false);
const confirm = () => {
    isOpen.value = false;
    emit('confirm');
};
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogTrigger as-child
            ><Button v-bind="$attrs" :variant="variant" :size="size" type="button"
                ><slot>{{ action }}</slot></Button
            ></DialogTrigger
        >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>{{ description }}</DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button variant="ghost" type="button" @click="isOpen = false">{{ $t('Annuler') }}</Button>
                <Button :variant="destructive ? 'destructive' : 'default'" type="button" @click="confirm">{{
                    action
                }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
