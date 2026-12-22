<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineOptions({
    layout: {
        title: 'Créer un compte',
        description: 'Un compte apprenant, pour suivre des cours et passer des examens.',
    },
});
const props = defineProps<{ passwordRules: string; institutions: { id: number; name: string; city: string }[] }>();

const form = useForm({
    name: '',
    email: '',
    institution_id: props.institutions[0]?.id ?? null,
    password: '',
    password_confirmation: '',
});
const submit = () => form.submit(store(), { onError: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head :title="$t('Créer un compte')" />
    <form class="grid gap-5" @submit.prevent="submit">
        <Field
            :label="$t('Prénom et nom')"
            for="name"
            :hint="$t('Tel qu\'il apparaîtra sur vos certificats.')"
            :error="form.errors.name"
        >
            <Input id="name" v-model="form.name" v-focus name="name" required autocomplete="name" />
        </Field>
        <Field :label="$t('Adresse e-mail')" for="email" :error="form.errors.email">
            <Input id="email" v-model="form.email" type="email" name="email" required autocomplete="email" dir="ltr" />
        </Field>
        <Field :label="$t('Établissement')" for="institution" :error="form.errors.institution_id">
            <NativeSelect id="institution" v-model="form.institution_id" name="institution_id" required>
                <option v-for="institution in institutions" :key="institution.id" :value="institution.id">
                    {{ $join(institution.name, institution.city) }}
                </option>
            </NativeSelect>
        </Field>
        <Field :label="$t('Mot de passe')" for="password" :error="form.errors.password">
            <PasswordInput
                id="password"
                v-model="form.password"
                name="password"
                required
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
                required
                autocomplete="new-password"
                :passwordrules="passwordRules"
            />
        </Field>
        <Button type="submit" size="lg" :disabled="form.processing" data-test="register-user-button"
            ><Spinner v-if="form.processing" />{{ $t('Créer mon compte') }}</Button
        >
    </form>
    <p class="mt-6 text-sm text-ink-soft">
        {{ $t('Déjà un compte ?') }}
        <Link :href="login()" class="text-pen-blue underline underline-offset-4">{{ $t('Se connecter') }}</Link>
    </p>
</template>
