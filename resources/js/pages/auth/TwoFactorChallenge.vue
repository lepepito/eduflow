<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import { store } from '@/routes/two-factor/login';

defineOptions({
    layout: {
        title: 'Double authentification',
        description: "Ouvrez votre application d'authentification et recopiez le code à six chiffres.",
    },
});
const usesRecovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });

const submit = () =>
    form
        .transform((data) => (usesRecovery.value ? { recovery_code: data.recovery_code } : { code: data.code }))
        .submit(store(), { onError: () => form.reset('code') });

function toggle() {
    usesRecovery.value = !usesRecovery.value;
    form.reset();
    form.clearErrors();
}
</script>

<template>
    <Head :title="$t('Double authentification')" />
    <form class="grid gap-5" @submit.prevent="submit">
        <Field
            v-if="usesRecovery"
            :label="$t('Code de secours')"
            for="recovery_code"
            :error="form.errors.recovery_code"
        >
            <Input id="recovery_code" v-model="form.recovery_code" v-focus name="recovery_code" required dir="ltr" />
        </Field>
        <div v-else class="grid gap-2" dir="ltr">
            <InputOTP
                id="otp"
                v-model="form.code"
                :maxlength="6"
                :disabled="form.processing"
                autofocus
                @complete="submit"
            >
                <InputOTPGroup><InputOTPSlot v-for="index in 6" :key="index" :index="index - 1" /></InputOTPGroup>
            </InputOTP>
            <InputError :message="form.errors.code" />
        </div>
        <Button type="submit" size="lg" :disabled="form.processing">{{ $t('Continuer') }}</Button>
    </form>
    <button type="button" class="mt-6 text-sm text-pen-blue underline underline-offset-4" @click="toggle">
        {{ usesRecovery ? $t("Utiliser l'application d'authentification") : $t('Utiliser un code de secours') }}
    </button>
</template>
