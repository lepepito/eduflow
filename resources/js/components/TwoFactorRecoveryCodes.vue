<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

const { recoveryCodesList, fetchRecoveryCodes, errors } = useTwoFactorAuth();
const isVisible = ref(false);

async function toggle() {
    if (!isVisible.value && recoveryCodesList.value.length === 0) {
        await fetchRecoveryCodes();
    }

    isVisible.value = !isVisible.value;
}
</script>

<template>
    <div class="border border-rule-strong p-5">
        <h3 class="font-bold">{{ $t('Codes de secours') }}</h3>
        <p class="mt-1 text-sm text-ink-soft">
            {{ $t("Ils ouvrent votre compte si vous perdez votre téléphone. Chacun ne sert qu'une fois.") }}
        </p>
        <p v-if="errors.length" class="mt-3 text-sm text-pen-red">
            {{ $t("Les codes n'ont pas pu être chargés. Rechargez la page.") }}
        </p>
        <ul v-if="isVisible" class="mt-4 grid grid-cols-1 gap-1 bg-tint p-4 font-mono text-sm sm:grid-cols-2" dir="ltr">
            <li v-for="code in recoveryCodesList" :key="code">{{ code }}</li>
        </ul>
        <div class="mt-4 flex flex-wrap gap-2">
            <Button variant="outline" @click="toggle">{{
                isVisible ? $t('Masquer les codes') : $t('Afficher les codes')
            }}</Button>
            <Form
                v-if="isVisible"
                v-bind="regenerateRecoveryCodes.form()"
                :options="{ preserveScroll: true }"
                @success="fetchRecoveryCodes"
                #default="{ processing }"
            >
                <Button variant="ghost" type="submit" :disabled="processing">{{
                    $t('Générer de nouveaux codes')
                }}</Button>
            </Form>
        </div>
    </div>
</template>
