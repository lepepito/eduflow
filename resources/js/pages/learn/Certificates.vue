<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, Download } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import learn from '@/routes/learn';

defineProps<{
    certificates: {
        id: number;
        data: Record<'number' | 'holder' | 'course' | 'hours' | 'institution' | 'issued_on', string>;
        status: 'valid' | 'revoked';
        issued_at: string;
        url: string;
        qr_code: string;
        revocation_reason: string | null;
    }[];
}>();
const { copy, copied, text } = useClipboard();
</script>

<template>
    <Head :title="$t('Certificats')" />
    <PageHeader
        :title="$t('Certificats')"
        :description="$t('Partagez le lien ou le PDF : chacun peut vérifier qu\'il est authentique, sans compte.')"
    />
    <EmptyState
        v-if="certificates.length === 0"
        :title="$t('Pas encore de certificat')"
        :body="
            $t(
                'Il est délivré dès que toutes les leçons d\'un cours sont terminées et que la note finale est suffisante.',
            )
        "
    />
    <ul class="grid grid-cols-1 gap-8 lg:grid-cols-2">
        <li
            v-for="certificate in certificates"
            :key="certificate.id"
            class="border-2 border-pen-blue p-1.5"
            :class="{ 'opacity-70': certificate.status === 'revoked' }"
        >
            <div class="flex h-full flex-col border border-rule-strong p-5 sm:p-6">
                <div class="flex items-start justify-between gap-5">
                    <div class="min-w-0">
                        <h2 class="text-xl leading-snug font-bold">{{ certificate.data.course }}</h2>
                        <p class="mt-2 hand text-2xl text-pen-blue">{{ certificate.data.holder }}</p>
                        <p class="mt-2 text-sm text-ink-soft">
                            {{ certificate.data.institution }}<br />{{
                                $t('Délivré le :date', { date: formatDate(certificate.issued_at) })
                            }}<br />{{ certificate.data.number }}
                        </p>
                    </div>
                    <img :src="certificate.qr_code" alt="" class="size-24 shrink-0 bg-white" />
                </div>
                <p v-if="certificate.status === 'revoked'" class="mt-4">
                    <StatusTag tone="red">{{ $t('Révoqué') }}</StatusTag> {{ certificate.revocation_reason }}
                </p>
                <div class="mt-auto flex flex-wrap gap-2 pt-5">
                    <Button as-child
                        ><a :href="learn.certificates.download.url(certificate.id)"
                            ><Download />{{ $t('Télécharger le PDF') }}</a
                        ></Button
                    >
                    <Button variant="outline" @click="copy(certificate.url)">
                        <template v-if="copied && text === certificate.url"><Check />{{ $t('Lien copié') }}</template>
                        <template v-else><Copy />{{ $t('Copier le lien') }}</template>
                    </Button>
                    <Button variant="ghost" as-child
                        ><a :href="certificate.url" target="_blank">{{ $t('Page de vérification') }}</a></Button
                    >
                </div>
            </div>
        </li>
    </ul>
</template>
