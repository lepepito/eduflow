<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { onUnmounted, ref } from 'vue';
import SectionTitle from '@/components/SectionTitle.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { disable, enable } from '@/routes/two-factor';

withDefaults(defineProps<{ requiresConfirmation?: boolean; twoFactorEnabled?: boolean }>(), {
    requiresConfirmation: false,
    twoFactorEnabled: false,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const isSetupOpen = ref(false);
onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <section>
        <SectionTitle
            :title="$t('Double authentification')"
            :description="
                twoFactorEnabled
                    ? $t('Activée. Un code à six chiffres est demandé à chaque connexion.')
                    : $t(
                          'Ajoute un code à six chiffres, donné par votre téléphone, à chaque connexion. Recommandée pour les correcteurs et les responsables.',
                      )
            "
        />
        <template v-if="twoFactorEnabled">
            <TwoFactorRecoveryCodes />
            <Form v-bind="disable.form()" class="mt-4" #default="{ processing }">
                <Button variant="outline" class="text-pen-red" type="submit" :disabled="processing">{{
                    $t('Désactiver')
                }}</Button>
            </Form>
        </template>
        <Button v-else-if="hasSetupData" @click="isSetupOpen = true">{{ $t("Reprendre l'activation") }}</Button>
        <Form v-else v-bind="enable.form()" @success="isSetupOpen = true" #default="{ processing }">
            <Button type="submit" :disabled="processing">{{ $t('Activer') }}</Button>
        </Form>
        <TwoFactorSetupModal
            v-model:is-open="isSetupOpen"
            :requires-confirmation="requiresConfirmation"
            :two-factor-enabled="twoFactorEnabled"
        />
    </section>
</template>
