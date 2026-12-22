<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: { title: 'Mot de passe oublié', description: 'Nous vous envoyons un lien pour en choisir un nouveau.' },
});
defineProps<{ status?: string }>();
const form = useForm({ email: '' });
</script>

<template>
    <Head :title="$t('Mot de passe oublié')" />
    <p v-if="status" class="mb-5 text-pen-green">{{ status }}</p>
    <form class="grid gap-5" @submit.prevent="form.submit(email())">
        <Field :label="$t('Adresse e-mail')" for="email" :error="form.errors.email">
            <Input id="email" v-model="form.email" v-focus type="email" name="email" required dir="ltr" />
        </Field>
        <Button type="submit" size="lg" :disabled="form.processing" data-test="email-password-reset-link-button">{{
            $t('Envoyer le lien')
        }}</Button>
    </form>
    <Link :href="login()" class="mt-6 inline-block text-sm text-pen-blue underline underline-offset-4">{{
        $t('Retour à la connexion')
    }}</Link>
</template>
