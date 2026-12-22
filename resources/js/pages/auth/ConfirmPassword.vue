<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: { title: 'Confirmez votre mot de passe', description: 'Cette page touche à la sécurité de votre compte.' },
});
const form = useForm({ password: '' });
</script>

<template>
    <Head :title="$t('Confirmez votre mot de passe')" />
    <form class="grid gap-5" @submit.prevent="form.submit(store(), { onError: () => form.reset() })">
        <Field :label="$t('Mot de passe')" for="password" :error="form.errors.password">
            <PasswordInput
                id="password"
                v-model="form.password"
                name="password"
                required
                autofocus
                autocomplete="current-password"
            />
        </Field>
        <Button type="submit" size="lg" :disabled="form.processing" data-test="confirm-password-button">{{
            $t('Continuer')
        }}</Button>
    </form>
</template>
