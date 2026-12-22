<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import StatusTag from '@/components/StatusTag.vue';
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
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import admin from '@/routes/admin';
import type { Paginated } from '@/types';

type Offer = {
    id: number;
    kind: 'pack' | 'subscription';
    title: string;
    description: string | null;
    price_cents: number;
    interval: 'month' | 'year' | null;
    is_active: boolean;
    institution: string;
    courses: { id: number; title: string }[];
};
const props = defineProps<{
    orders: Paginated<{
        reference: string;
        label: string;
        total_cents: number;
        discount_cents: number;
        status: 'pending' | 'paid' | 'failed';
        created_at: string;
        buyer: string;
        institution: string;
        invoice: string | null;
        coupon: string | null;
    }>;
    offers: Offer[];
    coupons: {
        id: number;
        code: string;
        percent_off: number;
        max_uses: number | null;
        used_count: number;
        expires_at: string | null;
        institution: string;
        is_usable: boolean;
    }[];
    institutions: { id: number; name: string }[];
    courses: { id: number; title: string; institution_id: number }[];
}>();
const keep = { preserveScroll: true };
const states = { pending: ['amber', 'En attente'], paid: ['green', 'Payée'], failed: ['red', 'Refusée'] } as const;

const isOffering = ref(false);
const offer = useForm({
    institution_id: props.institutions[0]?.id ?? null,
    kind: 'pack' as Offer['kind'],
    title: '',
    description: '',
    price_cents: 0,
    interval: 'month' as Offer['interval'],
    courses: [] as number[],
});
const price = computed({
    get: () => offer.price_cents / 100,
    set: (value: number) => (offer.price_cents = Math.round((value || 0) * 100)),
});
const eligible = computed(() => props.courses.filter((course) => course.institution_id === offer.institution_id));
const coupon = useForm({
    institution_id: props.institutions[0]?.id ?? null,
    code: '',
    percent_off: 10,
    max_uses: null as number | null,
    expires_at: '',
});
</script>

<template>
    <Head :title="$t('Ventes')" />
    <PageHeader :title="$t('Ventes')"
        ><template #actions
            ><Button @click="isOffering = true"><Plus />{{ $t('Nouvelle offre') }}</Button></template
        ></PageHeader
    >

    <section class="mb-14">
        <SectionTitle :title="$t('Packs et abonnements')" />
        <ul class="border-t border-rule-strong">
            <li
                v-for="item in offers"
                :key="item.id"
                class="flex flex-wrap items-center gap-x-5 gap-y-2 border-b py-3"
                :class="{ 'opacity-60': !item.is_active }"
            >
                <div class="min-w-0 flex-1 basis-64">
                    <p class="font-medium">{{ item.title }}</p>
                    <p class="text-sm text-ink-soft">
                        {{ item.institution }} : {{ $join(...item.courses.map((course) => course.title)) }}
                    </p>
                </div>
                <span class="font-medium tabular"
                    >{{ formatMoney(item.price_cents)
                    }}<span v-if="item.interval" class="ms-1.5 font-normal text-ink-soft">{{
                        item.interval === 'month' ? $t('par mois') : $t('par an')
                    }}</span></span
                >
                <Button
                    variant="outline"
                    size="sm"
                    @click="router.put(admin.commerce.offers.toggle.url(item.id), {}, keep)"
                    >{{ item.is_active ? $t('Retirer de la vente') : $t('Remettre en vente') }}</Button
                >
            </li>
        </ul>
    </section>

    <section class="mb-14">
        <SectionTitle :title="$t('Codes promo')" />
        <ul class="border-t border-rule-strong">
            <li
                v-for="item in coupons"
                :key="item.id"
                class="flex flex-wrap items-center gap-x-5 gap-y-1 border-b py-3"
                :class="{ 'opacity-60': !item.is_usable }"
            >
                <span class="font-mono font-semibold" dir="ltr">{{ item.code }}</span
                ><span class="font-medium text-pen-green">-{{ item.percent_off }} %</span>
                <span class="min-w-0 flex-1 text-sm text-ink-soft"
                    >{{ item.institution }} :
                    {{
                        $join(
                            item.max_uses
                                ? $t(':used sur :quota utilisés', { used: item.used_count, quota: item.max_uses })
                                : $tn(item.used_count, ':count utilisation', ':count utilisations'),
                            item.expires_at && $t("jusqu'au :date", { date: formatDate(item.expires_at) }),
                        )
                    }}</span
                >
                <Button
                    v-if="item.is_usable"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="$t('Arrêter le code :code', { code: item.code })"
                    @click="router.delete(admin.commerce.coupons.destroy.url(item.id), keep)"
                    ><Trash2
                /></Button>
            </li>
        </ul>
        <form
            class="mt-4 flex flex-wrap items-end gap-3"
            @submit.prevent="
                coupon.submit(admin.commerce.coupons.store(), { ...keep, onSuccess: () => coupon.reset() })
            "
        >
            <Field :label="$t('Établissement')" for="coupon-institution"
                ><NativeSelect id="coupon-institution" v-model="coupon.institution_id" class="w-56"
                    ><option v-for="item in institutions" :key="item.id" :value="item.id">
                        {{ item.name }}
                    </option></NativeSelect
                ></Field
            >
            <Field :label="$t('Code')" for="code" :error="coupon.errors.code"
                ><Input id="code" v-model="coupon.code" required maxlength="30" class="w-36 uppercase" dir="ltr"
            /></Field>
            <Field :label="$t('Remise (%)')" for="percent" :error="coupon.errors.percent_off"
                ><Input
                    id="percent"
                    v-model.number="coupon.percent_off"
                    type="number"
                    min="1"
                    max="100"
                    required
                    class="w-24"
            /></Field>
            <Field :label="$t('Quota')" for="uses"
                ><Input
                    id="uses"
                    :model-value="coupon.max_uses ?? ''"
                    type="number"
                    min="1"
                    class="w-24"
                    @update:model-value="coupon.max_uses = $event === '' ? null : Number($event)"
            /></Field>
            <Field :label="$t('Expire le')" for="expires" :error="coupon.errors.expires_at"
                ><Input id="expires" v-model="coupon.expires_at" type="date" class="w-40"
            /></Field>
            <Button type="submit" variant="outline" :disabled="coupon.processing">{{ $t('Créer le code') }}</Button>
        </form>
    </section>

    <section>
        <SectionTitle :title="$t('Commandes')" />
        <div class="relative overflow-x-auto">
            <table class="w-full min-w-3xl">
                <thead class="border-b border-rule-strong text-sm text-ink-soft">
                    <tr>
                        <th class="py-2 text-start font-medium">{{ $t('Achat') }}</th>
                        <th class="py-2 text-start font-medium">{{ $t('Acheteur') }}</th>
                        <th class="py-2 text-start font-medium">{{ $t('Date') }}</th>
                        <th class="py-2 text-start font-medium">{{ $t('État') }}</th>
                        <th class="py-2 text-end font-medium">{{ $t('Montant') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="order in orders.data" :key="order.reference" class="border-b">
                        <td class="py-2.5 pe-4">
                            <span class="block font-medium">{{ order.label }}</span
                            ><span class="text-sm text-ink-soft" dir="ltr">{{
                                order.invoice ?? order.reference.slice(0, 8)
                            }}</span>
                        </td>
                        <td class="py-2.5 pe-4">
                            {{ order.buyer }}<span class="block text-sm text-ink-soft">{{ order.institution }}</span>
                        </td>
                        <td class="py-2.5 pe-4 text-sm">{{ formatDateTime(order.created_at) }}</td>
                        <td class="py-2.5 pe-4">
                            <StatusTag :tone="states[order.status][0]">{{ $t(states[order.status][1]) }}</StatusTag>
                        </td>
                        <td class="py-2.5 text-end font-medium tabular">
                            {{ formatMoney(order.total_cents)
                            }}<span v-if="order.coupon" class="block text-sm font-normal text-pen-green">{{
                                order.coupon
                            }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="orders" />
    </section>

    <Dialog v-model:open="isOffering">
        <DialogContent class="max-h-[92svh] overflow-y-auto">
            <form
                class="grid gap-5"
                @submit.prevent="
                    offer.submit(admin.commerce.offers.store(), {
                        ...keep,
                        onSuccess: () => ((isOffering = false), offer.reset()),
                    })
                "
            >
                <DialogHeader
                    ><DialogTitle>{{ $t('Nouvelle offre') }}</DialogTitle
                    ><DialogDescription>{{
                        $t(
                            "Un pack donne un accès durable à plusieurs cours. Un abonnement les ouvre tant qu'il est payé.",
                        )
                    }}</DialogDescription></DialogHeader
                >
                <div class="grid grid-cols-2 gap-4">
                    <Field :label="$t('Établissement')" for="offer-institution"
                        ><NativeSelect
                            id="offer-institution"
                            v-model="offer.institution_id"
                            @change="offer.courses = []"
                            ><option v-for="item in institutions" :key="item.id" :value="item.id">
                                {{ item.name }}
                            </option></NativeSelect
                        ></Field
                    >
                    <Field :label="$t('Type')" for="offer-kind"
                        ><NativeSelect id="offer-kind" v-model="offer.kind"
                            ><option value="pack">{{ $t('Pack') }}</option>
                            <option value="subscription">{{ $t('Abonnement') }}</option></NativeSelect
                        ></Field
                    >
                </div>
                <Field :label="$t('Titre')" for="offer-title" :error="offer.errors.title"
                    ><Input id="offer-title" v-model="offer.title" required maxlength="150"
                /></Field>
                <Field :label="$t('Description')" for="offer-description"
                    ><Textarea id="offer-description" v-model="offer.description" maxlength="500"
                /></Field>
                <div class="grid grid-cols-2 gap-4">
                    <Field :label="$t('Prix (MAD)')" for="offer-price" :error="offer.errors.price_cents"
                        ><Input id="offer-price" v-model.number="price" type="number" min="1" step="0.01" required
                    /></Field>
                    <Field v-if="offer.kind === 'subscription'" :label="$t('Période')" for="offer-interval"
                        ><NativeSelect id="offer-interval" v-model="offer.interval"
                            ><option value="month">{{ $t('Mois') }}</option>
                            <option value="year">{{ $t('Année') }}</option></NativeSelect
                        ></Field
                    >
                </div>
                <fieldset>
                    <legend class="mb-1.5 text-sm font-medium">{{ $t('Cours inclus') }}</legend>
                    <p v-if="eligible.length === 0" class="text-sm text-ink-soft">
                        {{ $t("Cet établissement n'a pas de cours payant.") }}
                    </p>
                    <label v-for="course in eligible" :key="course.id" class="flex items-center gap-2 py-0.5"
                        ><input
                            v-model="offer.courses"
                            type="checkbox"
                            :value="course.id"
                            class="size-4 accent-pen-blue"
                        />{{ course.title }}</label
                    >
                    <p v-if="offer.errors.courses" class="mt-1 text-sm text-pen-red">{{ offer.errors.courses }}</p>
                </fieldset>
                <DialogFooter
                    ><Button type="submit" :disabled="offer.processing">{{ $t("Créer l'offre") }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
