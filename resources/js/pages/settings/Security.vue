<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/user-password';

defineProps<{
    passwordRules: string;
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
}>();
const form = useForm({ current_password: '', password: '', password_confirmation: '' });
</script>

<template>
    <Head :title="$t('Sécurité')" />
    <section>
        <SectionTitle :title="$t('Changer de mot de passe')" />
        <form
            class="grid gap-5"
            @submit.prevent="form.submit(update(), { preserveScroll: true, onFinish: () => form.reset() })"
        >
            <Field :label="$t('Mot de passe actuel')" for="current_password" :error="form.errors.current_password">
                <PasswordInput
                    id="current_password"
                    v-model="form.current_password"
                    name="current_password"
                    autocomplete="current-password"
                />
            </Field>
            <Field :label="$t('Nouveau mot de passe')" for="password" :error="form.errors.password">
                <PasswordInput
                    id="password"
                    v-model="form.password"
                    name="password"
                    autocomplete="new-password"
                    :passwordrules="passwordRules"
                />
            </Field>
            <Field
                :label="$t('Mot de passe, une seconde fois')"
                for="password_confirmation"
                :error="form.errors.password_confirmation"
            >
                <PasswordInput
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    name="password_confirmation"
                    autocomplete="new-password"
                />
            </Field>
            <Button class="justify-self-start" :disabled="form.processing" data-test="update-password-button">{{
                $t('Enregistrer')
            }}</Button>
        </form>
    </section>
    <ManageTwoFactor
        v-if="canManageTwoFactor"
        :requires-confirmation="requiresConfirmation"
        :two-factor-enabled="twoFactorEnabled"
    />
</template>
