<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import SectionTitle from '@/components/SectionTitle.vue';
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
import { destroy } from '@/routes/profile';

const isOpen = ref(false);
const form = useForm({ password: '' });
</script>

<template>
    <section>
        <SectionTitle
            :title="$t('Supprimer mon compte')"
            :description="
                $t(
                    'Votre nom et votre adresse sont effacés. Les notes publiées et les certificats restent dans les archives de l\'établissement.',
                )
            "
        />
        <Dialog v-model:open="isOpen">
            <DialogTrigger as-child
                ><Button variant="outline" class="text-pen-red" data-test="delete-user-button">{{
                    $t('Supprimer mon compte')
                }}</Button></DialogTrigger
            >
            <DialogContent>
                <form
                    class="grid gap-5"
                    @submit.prevent="form.submit(destroy(), { preserveScroll: true, onError: () => form.reset() })"
                >
                    <DialogHeader>
                        <DialogTitle>{{ $t('Supprimer votre compte ?') }}</DialogTitle>
                        <DialogDescription>{{
                            $t("Cette action est définitive. Vous perdrez l'accès à vos cours.")
                        }}</DialogDescription>
                    </DialogHeader>
                    <Field :label="$t('Mot de passe')" for="delete-password" :error="form.errors.password">
                        <PasswordInput id="delete-password" v-model="form.password" name="password" required />
                    </Field>
                    <DialogFooter>
                        <Button type="button" variant="ghost" @click="isOpen = false">{{ $t('Annuler') }}</Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="form.processing"
                            data-test="confirm-delete-user-button"
                            >{{ $t('Supprimer mon compte') }}</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </section>
</template>
