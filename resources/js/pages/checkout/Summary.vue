<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CourseCover from '@/components/CourseCover.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import { index, show } from '@/routes/catalog';
import checkout from '@/routes/checkout';
import type { CourseCard } from '@/types';

const props = defineProps<{
    item: {
        type: 'course' | 'offer';
        id: number;
        title: string;
        price_cents: number;
        interval?: 'month' | 'year' | null;
        courses: CourseCard[];
    };
    coupon: { code: string; percent_off: number | null } | null;
}>();

const code = ref(props.coupon?.code ?? '');
const discount = computed(() => Math.round((props.item.price_cents * (props.coupon?.percent_off ?? 0)) / 100));
const form = useForm({
    type: props.item.type,
    id: props.item.id,
    coupon: props.coupon?.percent_off ? props.coupon.code : null,
});
const applyCoupon = () =>
    router.get(window.location.pathname, code.value ? { coupon: code.value } : {}, { preserveScroll: true });
</script>

<template>
    <Head :title="$t('Votre commande')" />
    <div class="max-w-3xl">
        <PageHeader
            :title="$t('Votre commande')"
            :back="
                item.type === 'course'
                    ? { label: item.title, href: show(item.courses[0].slug) }
                    : { label: $t('Catalogue'), href: index() }
            "
        />
        <div class="border border-rule-strong">
            <ul class="px-5 sm:px-7">
                <li v-for="course in item.courses" :key="course.slug" class="flex items-center gap-4 border-b py-4">
                    <CourseCover :title="course.title" :cover="course.cover" size="sm" />
                    <span class="min-w-0 flex-1"
                        ><span class="block font-medium">{{ course.title }}</span
                        ><span class="block text-sm text-ink-soft">{{ course.owner }}</span></span
                    >
                </li>
            </ul>
            <dl class="px-5 py-5 sm:px-7">
                <div class="flex justify-between py-1">
                    <dt>
                        {{
                            $join(
                                item.title,
                                item.interval && (item.interval === 'month' ? $t('un mois') : $t('un an')),
                            )
                        }}
                    </dt>
                    <dd class="tabular">{{ formatMoney(item.price_cents) }}</dd>
                </div>
                <div v-if="coupon?.percent_off" class="flex justify-between py-1 text-pen-green">
                    <dt>{{ $t('Code :code (-:n %)', { code: coupon.code, n: coupon.percent_off }) }}</dt>
                    <dd class="tabular">-{{ formatMoney(discount) }}</dd>
                </div>
                <div class="mt-3 flex justify-between border-t border-rule-strong pt-3 text-xl font-bold">
                    <dt>{{ $t('Total') }}</dt>
                    <dd class="tabular">{{ formatMoney(item.price_cents - discount) }}</dd>
                </div>
            </dl>
        </div>
        <div class="mt-6 flex flex-wrap items-end justify-between gap-6">
            <form class="max-w-xs flex-1" @submit.prevent="applyCoupon">
                <Field
                    :label="$t('Code promo')"
                    for="coupon"
                    :error="
                        coupon && !coupon.percent_off ? t('Ce code n\'est pas valable, ou il a expiré.') : undefined
                    "
                >
                    <div class="flex gap-2">
                        <Input
                            id="coupon"
                            v-model="code"
                            class="uppercase"
                            dir="ltr"
                            maxlength="30"
                            autocomplete="off"
                        /><Button type="submit" variant="outline">{{ $t('Appliquer') }}</Button>
                    </div>
                </Field>
            </form>
            <Button size="lg" :disabled="form.processing" @click="form.submit(checkout.place())">{{
                $t('Payer :amount', { amount: formatMoney(item.price_cents - discount) })
            }}</Button>
        </div>
    </div>
</template>
