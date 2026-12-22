<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy } from '@lucide/vue';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { confirm } from '@/routes/two-factor';

defineProps<{ requiresConfirmation: boolean; twoFactorEnabled: boolean }>();
const isOpen = defineModel<boolean>('isOpen');

const { copy, copied } = useClipboard();
const { qrCodeSvg, manualSetupKey, clearSetupData, fetchSetupData, errors } = useTwoFactorAuth();
const code = ref('');

watch(isOpen, async (open) => {
    code.value = '';

    if (open && !qrCodeSvg.value) {
        await fetchSetupData();
    }
});

function done() {
    clearSetupData();
    isOpen.value = false;
}
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ $t('Activer la double authentification') }}</DialogTitle>
                <DialogDescription>{{
                    $t(
                        "Scannez ce code avec une application d'authentification, puis recopiez les six chiffres qu'elle affiche.",
                    )
                }}</DialogDescription>
            </DialogHeader>
            <InputError
                v-if="errors.length"
                :message="$t('Le code n\'a pas pu être chargé. Fermez cette fenêtre et recommencez.')"
            />
            <div class="mx-auto flex size-52 items-center justify-center bg-white p-3 [&_svg]:size-full">
                <Spinner v-if="!qrCodeSvg" />
                <!-- SVG produit par notre propre serveur (Fortify). -->
                <div v-else class="size-full" v-html="qrCodeSvg" />
            </div>
            <div class="flex items-center gap-2 bg-tint px-3 py-2">
                <code class="min-w-0 flex-1 truncate text-sm" dir="ltr">{{ manualSetupKey }}</code>
                <Button
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="$t('Copier la clé')"
                    @click="copy(manualSetupKey ?? '')"
                    ><Check v-if="copied" class="text-pen-green" /><Copy v-else
                /></Button>
            </div>
            <Form
                v-if="requiresConfirmation"
                v-bind="confirm.form()"
                error-bag="confirmTwoFactorAuthentication"
                class="grid gap-4"
                @error="code = ''"
                @success="done"
                #default="{ errors: formErrors, processing }"
            >
                <input type="hidden" name="code" :value="code" />
                <div class="grid justify-items-center gap-2" dir="ltr">
                    <InputOTP id="otp" v-model="code" :maxlength="6" :disabled="processing">
                        <InputOTPGroup
                            ><InputOTPSlot v-for="index in 6" :key="index" :index="index - 1"
                        /></InputOTPGroup>
                    </InputOTP>
                    <InputError :message="formErrors?.code" />
                </div>
                <Button type="submit" :disabled="processing || code.length < 6">{{ $t('Activer') }}</Button>
            </Form>
            <Button v-else @click="done">{{ $t('Terminé') }}</Button>
        </DialogContent>
    </Dialog>
</template>
