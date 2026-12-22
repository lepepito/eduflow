<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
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
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import manage from '@/routes/manage';

type Certificate = {
    id: number;
    number: string;
    status: 'valid' | 'revoked';
    issued_at: string;
    revoked_at: string | null;
    revocation_reason: string | null;
    holder: string;
    course: string;
    url: string;
};
const props = defineProps<{ certificates: Certificate[] }>();
const search = ref('');
const shown = computed(() =>
    props.certificates.filter((c) =>
        `${c.holder} ${c.course} ${c.number}`.toLowerCase().includes(search.value.toLowerCase().trim()),
    ),
);
const revoking = ref<Certificate | null>(null);
const form = useForm({ reason: '' });
</script>

<template>
    <Head :title="$t('Certificats')" />
    <PageHeader
        :title="$t('Certificats')"
        :description="
            $t(
                'Signés à la publication des notes finales. Un certificat révoqué reste vérifiable et affiche son motif.',
            )
        "
    />
    <EmptyState v-if="certificates.length === 0" :title="$t('Aucun certificat délivré')" />
    <template v-else>
        <Input
            v-model="search"
            type="search"
            class="mb-5 max-w-72"
            :placeholder="$t('Nom, cours ou numéro')"
            :aria-label="$t('Chercher un certificat')"
        />
        <ul class="border-t border-rule-strong">
            <li
                v-for="certificate in shown"
                :key="certificate.id"
                class="flex flex-wrap items-center gap-x-5 gap-y-2 border-b py-3"
            >
                <div class="min-w-0 flex-1 basis-64">
                    <p><span class="hand text-lg text-pen-blue">{{ certificate.holder }}</span></p>
                    <p class="text-sm text-ink-soft">
                        {{ $join(certificate.course, certificate.number, formatDate(certificate.issued_at)) }}
                    </p>
                    <p v-if="certificate.revocation_reason" class="text-sm text-pen-red">
                        {{ certificate.revocation_reason }}
                    </p>
                </div>
                <StatusTag :tone="certificate.status === 'valid' ? 'green' : 'red'">{{
                    certificate.status === 'valid' ? $t('Valide') : $t('Révoqué')
                }}</StatusTag>
                <Button variant="outline" size="sm" as-child
                    ><a :href="certificate.url" target="_blank">{{ $t('Page de vérification') }}</a></Button
                >
                <Button
                    v-if="certificate.status === 'valid'"
                    variant="ghost"
                    size="sm"
                    class="text-pen-red"
                    @click="revoking = certificate"
                    >{{ $t('Révoquer') }}</Button
                >
            </li>
        </ul>
    </template>
    <Dialog :open="revoking !== null" @update:open="revoking = null">
        <DialogContent>
            <form
                v-if="revoking"
                class="grid gap-5"
                @submit.prevent="
                    form.submit(manage.certificates.revoke(revoking.id), {
                        preserveScroll: true,
                        onSuccess: () => ((revoking = null), form.reset()),
                    })
                "
            >
                <DialogHeader
                    ><DialogTitle>{{ $t('Révoquer le certificat de :name ?', { name: revoking.holder }) }}</DialogTitle
                    ><DialogDescription>{{
                        $t('La révocation est définitive et publique : toute personne qui scanne le QR code la verra.')
                    }}</DialogDescription></DialogHeader
                >
                <Field :label="$t('Motif, affiché publiquement')" for="reason" :error="form.errors.reason"
                    ><Textarea id="reason" v-model="form.reason" required minlength="10" maxlength="500"
                /></Field>
                <DialogFooter
                    ><Button type="submit" variant="destructive" :disabled="form.processing">{{
                        $t('Révoquer')
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
