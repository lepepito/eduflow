<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Landmark } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format';
import checkout from '@/routes/checkout';

/** Page de la banque simulée : elle ne ressemble volontairement ni à EduFlow ni à une vraie banque. */
const props = defineProps<{ order: { reference: string; label: string; total_cents: number }; merchant: string }>();
const form = useForm<{ outcome: 'accept' | 'refuse' }>({ outcome: 'accept' });
const answer = (outcome: 'accept' | 'refuse') => {
    form.outcome = outcome;
    form.submit(checkout.simulate(props.order.reference));
};
</script>

<template>
    <Head :title="$t('Banque de test')" />
    <main class="flex min-h-svh items-center justify-center bg-tint p-4">
        <div class="w-full max-w-md border bg-paper p-7">
            <p class="flex items-center gap-2 font-bold">
                <Landmark class="size-5" aria-hidden="true" />{{ $t('Banque de test') }}
            </p>
            <p class="mt-4 bg-pen-amber-soft px-3 py-2 text-sm text-pen-amber">
                {{ $t("Paiement simulé : aucune carte n'est demandée, aucun montant n'est débité.") }}
            </p>
            <dl class="mt-5">
                <div class="flex justify-between gap-4 border-b py-2">
                    <dt class="text-ink-soft">{{ $t('Marchand') }}</dt>
                    <dd class="text-end">{{ merchant }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b py-2">
                    <dt class="text-ink-soft">{{ $t('Achat') }}</dt>
                    <dd class="text-end">{{ order.label }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b py-2">
                    <dt class="text-ink-soft">{{ $t('Référence') }}</dt>
                    <dd dir="ltr">{{ order.reference }}</dd>
                </div>
                <div class="flex justify-between gap-4 py-3 text-xl font-bold">
                    <dt>{{ $t('Montant') }}</dt>
                    <dd class="tabular">{{ formatMoney(order.total_cents) }}</dd>
                </div>
            </dl>
            <div class="mt-4 grid gap-2">
                <Button size="lg" :disabled="form.processing" @click="answer('accept')">{{
                    $t('Accepter le paiement')
                }}</Button>
                <Button size="lg" variant="outline" :disabled="form.processing" @click="answer('refuse')">{{
                    $t('Refuser le paiement')
                }}</Button>
            </div>
        </div>
    </main>
</template>
