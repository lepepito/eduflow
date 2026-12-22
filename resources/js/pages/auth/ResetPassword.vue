<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { update } from '@/routes/password';

defineOptions({ layout: { title: 'Nouveau mot de passe' } });
const props = defineProps<{ token: string; email: string; passwordRules: string }>();
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <Head :title="$t('Nouveau mot de passe')" />
    <form
        class="grid gap-5"
        @submit.prevent="form.submit(update(), { onError: () => form.reset('password', 'password_confirmation') })"
    >
        <Field :label="$t('Adresse e-mail')" for="email" :error="form.errors.email">
            <Input id="email" v-model="form.email" type="email" name="email" readonly dir="ltr" />
        </Field>
        <Field :label="$t('Nouveau mot de passe')" for="password" :error="form.errors.password">
            <PasswordInput
                id="password"
                v-model="form.password"
                name="password"
                autofocus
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
        <Button type="submit" size="lg" :disabled="form.processing" data-test="reset-password-button">{{
            $t('Enregistrer le mot de passe')
        }}</Button>
    </form>
</template>
