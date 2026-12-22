<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ShieldCheck, UserPlus } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { reactive, ref, watch } from 'vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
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
import { Switch } from '@/components/ui/switch';
import { formatRelative } from '@/lib/format';
import admin from '@/routes/admin';
import type { Paginated, Role } from '@/types';

type Account = {
    id: number;
    name: string;
    email: string;
    registration_number: string | null;
    is_active: boolean;
    last_seen_at: string | null;
    institution_id: number | null;
    institution: string | null;
    roles: Role[];
    has_two_factor: boolean;
    extra_time_percent: number;
};
const props = defineProps<{
    users: Paginated<Account>;
    filters: { q?: string | null; role?: string | null; institution?: number | null };
    institutions: { id: number; name: string }[];
    roles: { value: Role; label: string }[];
}>();

const filters = reactive({
    q: props.filters.q ?? '',
    role: props.filters.role ?? '',
    institution: props.filters.institution ?? '',
});
watch(
    filters,
    useDebounceFn(
        () =>
            router.get(
                admin.users.index.url(),
                Object.fromEntries(Object.entries(filters).filter(([, value]) => value)),
                { preserveState: true, replace: true },
            ),
        300,
    ),
);

const editing = ref<Account | 'new' | null>(null);
const form = useForm({
    name: '',
    email: '',
    registration_number: '' as string | null,
    institution_id: null as number | null,
    is_active: true,
    roles: [] as Role[],
    extra_time_percent: 0,
});
const open = (user: Account | 'new') => {
    form.clearErrors();
    Object.assign(
        form,
        user === 'new'
            ? {
                  name: '',
                  email: '',
                  registration_number: '',
                  institution_id: props.institutions[0]?.id ?? null,
                  is_active: true,
                  roles: ['learner'],
                  extra_time_percent: 0,
              }
            : {
                  name: user.name,
                  email: user.email,
                  registration_number: user.registration_number,
                  institution_id: user.institution_id,
                  is_active: user.is_active,
                  roles: [...user.roles],
                  extra_time_percent: user.extra_time_percent,
              },
    );
    editing.value = user;
};
const save = () =>
    form.submit(
        editing.value === 'new' || !editing.value ? admin.users.store() : admin.users.update(editing.value.id),
        { preserveScroll: true, onSuccess: () => (editing.value = null) },
    );
const label = (role: Role) => props.roles.find((item) => item.value === role)?.label ?? role;
</script>

<template>
    <Head :title="$t('Comptes')" />
    <PageHeader :title="$t('Comptes')"
        ><template #actions
            ><Button @click="open('new')"><UserPlus />{{ $t('Créer un compte') }}</Button></template
        ></PageHeader
    >
    <div class="mb-5 flex flex-wrap gap-3">
        <Input
            v-model="filters.q"
            type="search"
            class="max-w-64"
            :placeholder="$t('Nom, e-mail ou matricule')"
            :aria-label="$t('Nom, e-mail ou matricule')"
        />
        <NativeSelect v-model="filters.role" class="w-52" :aria-label="$t('Rôle')"
            ><option value="">{{ $t('Tous les rôles') }}</option>
            <option v-for="role in roles" :key="role.value" :value="role.value">
                {{ $t(role.label) }}
            </option></NativeSelect
        >
        <NativeSelect v-model="filters.institution" class="w-60" :aria-label="$t('Établissement')"
            ><option value="">{{ $t('Tous les établissements') }}</option>
            <option v-for="institution in institutions" :key="institution.id" :value="institution.id">
                {{ institution.name }}
            </option></NativeSelect
        >
    </div>
    <div class="relative overflow-x-auto">
        <table class="w-full min-w-3xl">
            <thead class="border-b border-rule-strong text-sm text-ink-soft">
                <tr>
                    <th class="py-2 text-start font-medium">{{ $t('Nom') }}</th>
                    <th class="py-2 text-start font-medium">{{ $t('Rôles') }}</th>
                    <th class="py-2 text-start font-medium">{{ $t('Établissement') }}</th>
                    <th class="py-2 text-start font-medium">{{ $t('Dernière visite') }}</th>
                    <th><span class="sr-only">{{ $t('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="user in users.data"
                    :key="user.id"
                    class="border-b"
                    :class="{ 'opacity-60': !user.is_active }"
                >
                    <td class="py-2.5 pe-4">
                        <span class="flex items-center gap-1.5 font-medium"
                            >{{ user.name
                            }}<ShieldCheck
                                v-if="user.has_two_factor"
                                class="size-4 text-pen-green"
                                role="img"
                                :aria-label="$t('Double authentification activée')" /></span
                        ><span class="block text-sm text-ink-soft" dir="ltr">{{ user.email }}</span>
                    </td>
                    <td class="py-2.5 pe-4">
                        {{ $join(...user.roles.map((role) => $t(label(role))))
                        }}<span v-if="user.extra_time_percent" class="block text-sm text-pen-blue">{{
                            $t('Temps majoré de :n %', { n: user.extra_time_percent })
                        }}</span>
                    </td>
                    <td class="py-2.5 pe-4">{{ user.institution ?? $t('Plateforme') }}</td>
                    <td class="py-2.5 pe-4 text-sm text-ink-soft">
                        {{ formatRelative(user.last_seen_at)
                        }}<StatusTag v-if="!user.is_active" tone="red" class="ms-2">{{ $t('Désactivé') }}</StatusTag>
                    </td>
                    <td class="py-2.5 text-end">
                        <Button variant="ghost" size="sm" @click="open(user)">{{ $t('Modifier') }}</Button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <Pagination :page="users" />

    <Dialog :open="editing !== null" @update:open="editing = null">
        <DialogContent class="max-h-[92svh] overflow-y-auto">
            <form class="grid gap-5" @submit.prevent="save">
                <DialogHeader
                    ><DialogTitle>{{ editing === 'new' ? $t('Nouveau compte') : $t('Modifier le compte') }}</DialogTitle
                    ><DialogDescription>{{
                        editing === 'new'
                            ? $t('La personne reçoit un lien pour choisir son mot de passe.')
                            : $t('Un changement de rôle prend effet à la page suivante.')
                    }}</DialogDescription></DialogHeader
                >
                <Field :label="$t('Prénom et nom')" for="name" :error="form.errors.name"
                    ><Input id="name" v-model="form.name" required
                /></Field>
                <Field :label="$t('Adresse e-mail')" for="email" :error="form.errors.email"
                    ><Input id="email" v-model="form.email" type="email" required dir="ltr"
                /></Field>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <Field :label="$t('Établissement')" for="institution" :error="form.errors.institution_id"
                        ><NativeSelect id="institution" v-model="form.institution_id"
                            ><option :value="null">{{ $t('Aucun (plateforme)') }}</option>
                            <option v-for="institution in institutions" :key="institution.id" :value="institution.id">
                                {{ institution.name }}
                            </option></NativeSelect
                        ></Field
                    >
                    <Field :label="$t('Matricule')" for="registration" :error="form.errors.registration_number"
                        ><Input
                            id="registration"
                            :model-value="form.registration_number ?? ''"
                            maxlength="50"
                            @update:model-value="form.registration_number = String($event)"
                    /></Field>
                </div>
                <fieldset>
                    <legend class="mb-1.5 text-sm font-medium">{{ $t('Rôles') }}</legend>
                    <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                        <label v-for="role in roles" :key="role.value" class="flex items-center gap-2"
                            ><input
                                v-model="form.roles"
                                type="checkbox"
                                :value="role.value"
                                class="size-4 accent-pen-blue"
                            />{{ $t(role.label) }}</label
                        >
                    </div>
                    <p v-if="form.errors.roles" class="mt-1 text-sm text-pen-red">{{ form.errors.roles }}</p>
                </fieldset>
                <Field
                    :label="$t('Temps additionnel aux examens (%)')"
                    for="extra"
                    :hint="$t('33 pour un tiers temps. S\'applique aux épreuves commencées ensuite.')"
                    :error="form.errors.extra_time_percent"
                    ><Input
                        id="extra"
                        v-model.number="form.extra_time_percent"
                        type="number"
                        min="0"
                        max="100"
                        class="w-24"
                /></Field>
                <label class="flex items-center gap-3"
                    ><Switch v-model="form.is_active" />{{ $t('Compte actif') }}</label
                >
                <DialogFooter
                    ><Button type="submit" :disabled="form.processing">{{ $t('Enregistrer') }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
