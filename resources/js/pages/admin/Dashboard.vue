<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import ColumnChart from '@/components/charts/ColumnChart.vue';
import Field from '@/components/Field.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import StatTile from '@/components/StatTile.vue';
import StatusTag from '@/components/StatusTag.vue';
import TodayLine from '@/components/TodayLine.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatBytes, formatDate, formatMoney, formatNumber, formatRelative } from '@/lib/format';
import { t } from '@/lib/i18n';
import admin from '@/routes/admin';

type Institution = {
    id: number;
    name: string;
    city: string;
    users_count: number;
    courses_count: number;
    enrollments: number;
};
const props = defineProps<{
    revenue: { month: number; previous: number; orders: number; average: number; total: number; failed: number };
    weeks: { from: string; cents: number }[];
    items: { label: string; sales: number; cents: number }[];
    orders: {
        reference: string;
        label: string;
        total_cents: number;
        status: 'pending' | 'paid' | 'failed';
        created_at: string;
        buyer: string;
    }[];
    usage: { users: number; online: number; storage: number };
    institutions: Institution[];
    roles: { label: string; count: number }[];
}>();

const chart = computed(() =>
    props.weeks.map((week) => ({
        label: formatDate(week.from, 'short'),
        value: week.cents / 100,
        detail: t('semaine du :date', { date: formatDate(week.from, 'short') }),
    })),
);
const change = computed(() =>
    props.revenue.previous === 0
        ? null
        : Math.round(((props.revenue.month - props.revenue.previous) / props.revenue.previous) * 100),
);
const best = computed(() => Math.max(1, ...props.items.map((item) => item.cents)));
const states = { pending: ['amber', 'En attente'], paid: ['green', 'Payée'], failed: ['red', 'Refusée'] } as const;

const editing = ref<Institution | 'new' | null>(null);
const form = useForm({ name: '', city: '' });
const open = (institution: Institution | 'new') => {
    form.clearErrors();
    Object.assign(
        form,
        institution === 'new' ? { name: '', city: '' } : { name: institution.name, city: institution.city },
    );
    editing.value = institution;
};
const save = () =>
    form.submit(
        editing.value === 'new' || !editing.value
            ? admin.institutions.store()
            : admin.institutions.update(editing.value.id),
        { preserveScroll: true, onSuccess: () => (editing.value = null) },
    );
</script>

<template>
    <Head :title="$t('Tableau de bord')" />
    <TodayLine />
    <div class="mt-8 grid grid-cols-2 gap-x-8 lg:grid-cols-4">
        <StatTile :label="$t('Revenus, 30 jours')" :value="formatMoney(revenue.month)"
            ><template v-if="change !== null">{{
                $t(':change % par rapport aux 30 jours précédents', { change: change > 0 ? `+${change}` : change })
            }}</template
            ><template v-else>{{ $tn(revenue.orders, ':count commande', ':count commandes') }}</template></StatTile
        >
        <StatTile
            :label="$t('Panier moyen')"
            :value="formatMoney(revenue.average)"
            :detail="$tn(revenue.failed, ':count paiement refusé', ':count paiements refusés')"
        />
        <StatTile
            :label="$t('Comptes actifs')"
            :value="formatNumber(usage.users)"
            :detail="$t(':n en ligne', { n: usage.online })"
        />
        <StatTile
            :label="$t('Fichiers')"
            :value="formatBytes(usage.storage)"
            :detail="$t('vidéos, documents et copies')"
        />
    </div>

    <div class="mt-12 grid grid-cols-1 gap-x-12 gap-y-12 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <ColumnChart
            :title="$t('Revenus')"
            :value-label="$t('MAD par semaine, sur douze semaines')"
            :data="chart"
            :label-every="3"
            :height="230"
            :format="(value) => formatNumber(value)"
        />
        <section>
            <SectionTitle :title="$t('Ce qui se vend')" />
            <ul class="border-t border-rule-strong">
                <li v-for="item in items" :key="item.label" class="border-b py-2.5">
                    <p class="flex justify-between gap-4">
                        <span class="font-medium">{{ item.label }}</span
                        ><span class="tabular">{{ formatMoney(item.cents) }}</span>
                    </p>
                    <p class="mt-1.5 flex items-center gap-3">
                        <span class="h-1.5 flex-1 bg-rule"
                            ><span
                                class="block h-full bg-pen-blue"
                                :style="{ width: `${(item.cents / best) * 100}%` }" /></span
                        ><span class="w-20 text-end text-sm text-ink-soft">{{
                            $tn(item.sales, ':count vente', ':count ventes')
                        }}</span>
                    </p>
                </li>
            </ul>
        </section>
    </div>

    <div class="mt-14 grid grid-cols-1 gap-x-12 gap-y-12 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <section>
            <SectionTitle
                :title="$t('Établissements')"
                :description="$t('Les données de l\'un ne sont jamais visibles de l\'autre.')"
                ><Button size="sm" variant="outline" @click="open('new')"
                    ><Plus />{{ $t('Ajouter') }}</Button
                ></SectionTitle
            >
            <ul class="border-t border-rule-strong">
                <li
                    v-for="institution in institutions"
                    :key="institution.id"
                    class="flex flex-wrap items-center gap-x-5 gap-y-1 border-b py-3"
                >
                    <span class="min-w-0 flex-1 basis-48"
                        ><span class="block font-medium">{{ institution.name }}</span
                        ><span class="block text-sm text-ink-soft">{{ institution.city }}</span></span
                    >
                    <span class="text-sm text-ink-soft">{{
                        $join(
                            $tn(institution.users_count, ':count compte', ':count comptes'),
                            $t(':count cours', { count: institution.courses_count }),
                            $tn(institution.enrollments, ':count inscription', ':count inscriptions'),
                        )
                    }}</span>
                    <Button variant="ghost" size="sm" @click="open(institution)">{{ $t('Modifier') }}</Button>
                </li>
            </ul>
        </section>
        <section>
            <SectionTitle :title="$t('Dernières commandes')" />
            <ul class="border-t border-rule-strong">
                <li v-for="order in orders" :key="order.reference" class="flex items-center gap-3 border-b py-2.5">
                    <span class="min-w-0 flex-1"
                        ><span class="block truncate font-medium">{{ order.label }}</span
                        ><span class="block text-sm text-ink-soft">{{
                            $join(order.buyer, formatRelative(order.created_at))
                        }}</span></span
                    ><StatusTag v-if="order.status !== 'paid'" :tone="states[order.status][0]">{{
                        $t(states[order.status][1])
                    }}</StatusTag
                    ><span class="font-medium tabular">{{ formatMoney(order.total_cents) }}</span>
                </li>
            </ul>
        </section>
    </div>

    <Dialog :open="editing !== null" @update:open="editing = null">
        <DialogContent>
            <form class="grid gap-5" @submit.prevent="save">
                <DialogHeader
                    ><DialogTitle>{{
                        editing === 'new' ? $t('Nouvel établissement') : $t("Modifier l'établissement")
                    }}</DialogTitle
                    ><DialogDescription>{{
                        $t('Son nom figure sur les certificats et les factures.')
                    }}</DialogDescription></DialogHeader
                >
                <Field :label="$t('Nom')" for="name" :error="form.errors.name"
                    ><Input id="name" v-model="form.name" required maxlength="150"
                /></Field>
                <Field :label="$t('Ville')" for="city" :error="form.errors.city"
                    ><Input id="city" v-model="form.city" required maxlength="100"
                /></Field>
                <DialogFooter
                    ><Button type="submit" :disabled="form.processing">{{ $t('Enregistrer') }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
