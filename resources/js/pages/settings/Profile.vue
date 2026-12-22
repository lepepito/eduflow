<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed } from 'vue';
import DeleteUser from '@/components/DeleteUser.vue';
import Field from '@/components/Field.vue';
import SectionTitle from '@/components/SectionTitle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { exportMethod, update } from '@/routes/profile';

const page = usePage();
const user = computed(() => page.props.auth.user!);
const form = useForm({ name: user.value.name, email: user.value.email });
</script>

<template>
    <Head :title="$t('Profil')" />
    <section>
        <form class="grid gap-5" @submit.prevent="form.submit(update())">
            <Field
                :label="$t('Prénom et nom')"
                for="name"
                :hint="$t('Tel qu\'il apparaîtra sur vos certificats.')"
                :error="form.errors.name"
            >
                <Input id="name" v-model="form.name" name="name" required autocomplete="name" />
            </Field>
            <Field :label="$t('Adresse e-mail')" for="email" :error="form.errors.email">
                <Input
                    id="email"
                    v-model="form.email"
                    type="email"
                    name="email"
                    required
                    autocomplete="username"
                    dir="ltr"
                />
            </Field>
            <Button
                class="justify-self-start"
                :disabled="form.processing || !form.isDirty"
                data-test="update-profile-button"
                >{{ $t('Enregistrer') }}</Button
            >
        </form>
    </section>
    <section>
        <SectionTitle
            :title="$t('Mes données')"
            :description="$t('Un fichier JSON avec votre profil, vos inscriptions, vos notes et vos messages.')"
        />
        <Button variant="outline" as-child
            ><a :href="exportMethod.url()"><Download />{{ $t('Télécharger mes données') }}</a></Button
        >
    </section>
    <DeleteUser />
</template>
