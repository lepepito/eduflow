<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({ layout: { title: 'Se connecter' } });
defineProps<{
    status?: string;
    canResetPassword: boolean;
    demoAccounts: { role: string; name: string; email: string }[];
}>();

const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.submit(store(), { onError: () => form.reset('password') });

// Uniquement en mode démonstration : ouvre un compte de test en un clic.
function openDemo(email: string) {
    form.email = email;
    form.password = 'password';
    submit();
}
</script>

<template>
    <Head :title="$t('Se connecter')" />
    <p v-if="status" class="text-pen-green mb-5">{{ status }}</p>

    <form class="grid gap-5" @submit.prevent="submit">
        <Field :label="$t('Adresse e-mail')" for="email" :error="form.errors.email">
            <Input id="email" v-model="form.email" v-focus type="email" name="email" required autocomplete="email" dir="ltr" />
        </Field>
        <Field :label="$t('Mot de passe')" for="password" :error="form.errors.password">
            <PasswordInput id="password" v-model="form.password" name="password" required autocomplete="current-password" />
        </Field>
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <label class="flex items-center gap-2"><Checkbox v-model="form.remember" />{{ $t('Rester connecté') }}</label>
            <Link v-if="canResetPassword" :href="request()" class="text-pen-blue underline underline-offset-4">{{ $t('Mot de passe oublié') }}</Link>
        </div>
        <Button type="submit" size="lg" :disabled="form.processing" data-test="login-button"><Spinner v-if="form.processing" />{{ $t('Se connecter') }}</Button>
    </form>

    <p class="text-ink-soft mt-6 text-sm">
        {{ $t('Pas encore de compte ?') }}
        <Link :href="register()" class="text-pen-blue underline underline-offset-4">{{ $t('Créer un compte') }}</Link>
    </p>

    <section v-if="demoAccounts.length" class="mt-8 border-t pt-5">
        <h2 class="font-bold">{{ $t('Comptes de démonstration') }}</h2>
        <ul class="mt-2 grid grid-cols-1 gap-x-4 min-[26rem]:grid-cols-2">
            <li v-for="account in demoAccounts" :key="account.email">
                <button type="button" class="hover:text-pen-blue group w-full py-1.5 text-start" :disabled="form.processing" @click="openDemo(account.email)">
                    <span class="group-hover:marker block w-fit px-1 -mx-1 font-medium">{{ account.name }}</span>
                    <span class="text-ink-soft block text-sm">{{ $t(account.role) }}</span>
                </button>
            </li>
        </ul>
    </section>
</template>
