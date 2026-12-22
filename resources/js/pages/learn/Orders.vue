<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusTag from '@/components/StatusTag.vue';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney } from '@/lib/format';
import { index as catalog } from '@/routes/catalog';
import checkout from '@/routes/checkout';
import learn from '@/routes/learn';

defineProps<{
    orders: {
        reference: string;
        label: string;
        subtotal_cents: number;
        discount_cents: number;
        total_cents: number;
        status: 'pending' | 'paid' | 'failed';
        created_at: string;
        paid_at: string | null;
        invoice: string | null;
    }[];
    subscription: { status: string; ends_at: string; offer: { title: string; interval: string } } | null;
}>();
const states = { pending: ['amber', 'En attente'], paid: ['green', 'Payée'], failed: ['red', 'Refusée'] } as const;
</script>

<template>
    <Head :title="$t('Paiements')" />
    <PageHeader :title="$t('Paiements')" />
    <p v-if="subscription" class="mb-8 border-s-4 border-pen-green ps-4">
        <strong>{{ subscription.offer.title }}</strong><br />{{
            $t("Actif jusqu'au :date", { date: formatDate(subscription.ends_at) })
        }}
    </p>
    <EmptyState
        v-if="orders.length === 0"
        :title="$t('Aucun paiement')"
        :body="$t('Vos achats et vos factures apparaîtront ici.')"
    >
        <Button variant="outline" as-child><Link :href="catalog()">{{ $t('Voir le catalogue') }}</Link></Button>
    </EmptyState>
    <div v-else class="relative overflow-x-auto">
        <table class="w-full min-w-xl text-start">
            <thead class="border-b border-rule-strong text-sm text-ink-soft">
                <tr>
                    <th class="py-2 text-start font-medium">{{ $t('Achat') }}</th>
                    <th class="py-2 text-start font-medium">{{ $t('Date') }}</th>
                    <th class="py-2 text-start font-medium">{{ $t('État') }}</th>
                    <th class="py-2 text-end font-medium">{{ $t('Montant') }}</th>
                    <th class="py-2"><span class="sr-only">{{ $t('Facture') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="order in orders" :key="order.reference" class="border-b">
                    <td class="py-3 pe-4 font-medium">
                        {{ order.label
                        }}<span class="block text-sm font-normal text-ink-soft" dir="ltr">{{
                            order.invoice ?? order.reference.slice(0, 8)
                        }}</span>
                    </td>
                    <td class="py-3 pe-4">{{ formatDate(order.created_at) }}</td>
                    <td class="py-3 pe-4">
                        <StatusTag :tone="states[order.status][0]">{{ $t(states[order.status][1]) }}</StatusTag>
                    </td>
                    <td class="py-3 text-end font-medium tabular">{{ formatMoney(order.total_cents) }}</td>
                    <td class="py-3 ps-6 text-end">
                        <a
                            v-if="order.invoice"
                            :href="learn.orders.invoice.url(order.reference)"
                            class="text-pen-blue underline underline-offset-4"
                            >{{ $t('Facture') }}</a
                        >
                        <a
                            v-else-if="order.status === 'pending'"
                            :href="checkout.simulated.url(order.reference)"
                            class="text-pen-blue underline underline-offset-4"
                            >{{ $t('Payer') }}</a
                        >
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
