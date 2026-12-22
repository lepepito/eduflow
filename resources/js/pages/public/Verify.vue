<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { FileCheck2, ShieldAlert, ShieldCheck, ShieldX } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import { file as fileRoute } from '@/routes/certificates';

type Result = {
    verdict: 'valid' | 'revoked' | 'invalid';
    token?: string;
    data?: Record<'number' | 'holder' | 'course' | 'hours' | 'institution' | 'issued_on', string>;
    fingerprint?: string;
    revoked_at?: string | null;
    revocation_reason?: string | null;
    file?: string;
};
const props = defineProps<{ result: Result | null; publicKey: string }>();

const form = useForm<{ file: File | null; token: string }>({ file: null, token: '' });
const isDragging = ref(false);
const input = ref<HTMLInputElement>();

function check(file: File | undefined) {
    if (file) {
        form.file = file;
        form.submit(fileRoute(), { forceFormData: true, onFinish: () => form.reset() });
    }
}

function drop(event: DragEvent) {
    isDragging.value = false;
    check(event.dataTransfer?.files[0]);
}

const verdicts = {
    valid: { icon: ShieldCheck, title: 'Certificat valide', box: 'border-pen-green', text: 'text-pen-green' },
    revoked: { icon: ShieldAlert, title: 'Certificat révoqué', box: 'border-pen-amber', text: 'text-pen-amber' },
    invalid: { icon: ShieldX, title: 'Certificat invalide', box: 'border-pen-red', text: 'text-pen-red' },
};
const verdict = computed(() => (props.result ? verdicts[props.result.verdict] : null));
const explanation = computed(() => {
    switch (props.result?.verdict) {
        case 'valid':
            return props.result.file
                ? t("Ce fichier est identique à celui délivré par l'établissement.")
                : t(
                      "La signature de l'établissement est authentique. Comparez ces informations à celles du document reçu, ou déposez le PDF ci-dessous.",
                  );
        case 'revoked':
            return t('Ce certificat a bien été délivré, puis retiré le :date.', {
                date: formatDate(props.result.revoked_at),
            });
        default:
            return props.result?.file
                ? t("Ce fichier n'est pas un certificat délivré par EduFlow, ou il a été modifié depuis.")
                : t('Aucun certificat authentique ne correspond à ce lien.');
    }
});
const rows = computed(() => {
    const data = props.result?.data;

    return data
        ? [
              { label: 'Titulaire', value: data.holder, isHand: true },
              { label: 'Cours', value: data.course },
              { label: 'Volume', value: `${data.hours} h` },
              { label: 'Établissement', value: data.institution },
              { label: 'Délivré le', value: formatDate(data.issued_on) },
              { label: 'Numéro', value: data.number },
          ]
        : [];
});
</script>

<template>
    <Head :title="$t('Vérifier un certificat')" />
    <div class="mx-auto max-w-3xl px-4 py-10 sm:px-8">
        <PageHeader
            :title="$t('Vérifier un certificat')"
            :description="
                $t(
                    'Scannez le QR code imprimé sur le certificat, ou déposez ici le PDF reçu. Le fichier est comparé puis oublié : il n\'est pas conservé.',
                )
            "
        />

        <section v-if="result && verdict" class="mb-10 border-2" :class="verdict.box" role="status">
            <div class="flex items-start gap-4 p-5 sm:p-6">
                <component :is="verdict.icon" class="size-10 shrink-0" :class="verdict.text" aria-hidden="true" />
                <div>
                    <h2 class="text-2xl font-bold" :class="verdict.text">{{ $t(verdict.title) }}</h2>
                    <p v-if="result.file" class="text-sm break-all text-ink-soft">{{ result.file }}</p>
                    <p class="mt-1.5">{{ explanation }}</p>
                    <p v-if="result.revocation_reason" class="mt-1.5">
                        {{ $t('Motif : :reason', { reason: result.revocation_reason }) }}
                    </p>
                </div>
            </div>
            <dl v-if="rows.length" class="border-t px-5 py-2 sm:px-6">
                <div
                    v-for="row in rows"
                    :key="row.label"
                    class="grid grid-cols-1 gap-x-6 border-b py-2.5 last:border-b-0 sm:grid-cols-[10rem_minmax(0,1fr)]"
                >
                    <dt class="text-ink-soft">{{ $t(row.label) }}</dt>
                    <dd class="font-medium" :class="{ 'hand text-lg leading-snug text-pen-blue': row.isHand }">
                        {{ row.value }}
                    </dd>
                </div>
            </dl>
        </section>

        <div
            class="flex flex-col items-center border-2 border-dashed border-rule-strong px-6 py-12 text-center"
            :class="{ 'border-pen-blue bg-pen-blue-soft': isDragging }"
            @dragover.prevent="isDragging = true"
            @dragleave="isDragging = false"
            @drop.prevent="drop"
        >
            <FileCheck2 class="size-10 text-pen-blue" aria-hidden="true" />
            <p class="mt-3 font-bold">{{ $t('Déposez le PDF du certificat') }}</p>
            <p class="text-sm text-ink-soft">{{ $t('Le moindre octet modifié est détecté.') }}</p>
            <Button class="mt-4" :disabled="form.processing" @click="input?.click()">{{
                form.processing ? $t('Vérification…') : $t('Choisir un fichier')
            }}</Button>
            <input
                ref="input"
                type="file"
                accept="application/pdf"
                class="sr-only"
                tabindex="-1"
                :aria-label="$t('PDF du certificat')"
                @change="check(($event.target as HTMLInputElement).files?.[0])"
            />
            <InputError class="mt-3" :message="form.errors.file" />
        </div>

        <details class="mt-8 text-sm text-ink-soft">
            <summary class="cursor-pointer">{{ $t('Comment la vérification fonctionne') }}</summary>
            <p class="mt-2">
                {{
                    $t(
                        "Le nom, le cours, la date et le numéro sont signés avec une clé que seul l'établissement possède (Ed25519). Cette page recalcule la vérification avec la clé publique ci-dessous. Changer une seule lettre rend la signature fausse.",
                    )
                }}
            </p>
            <p class="mt-2 bg-tint px-3 py-2 font-mono text-xs break-all" dir="ltr">{{ publicKey }}</p>
            <p v-if="result?.fingerprint" class="mt-2">{{ $t('Empreinte du certificat (SHA-256)') }}</p>
            <p v-if="result?.fingerprint" class="mt-1 bg-tint px-3 py-2 font-mono text-xs break-all" dir="ltr">
                {{ result.fingerprint }}
            </p>
        </details>
    </div>
</template>
