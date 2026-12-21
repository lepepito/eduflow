<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { TabLinks } from '@/components/ui/tabs';
import { edit as appearance } from '@/routes/appearance';
import { edit as profile } from '@/routes/profile';
import { edit as security } from '@/routes/security';
</script>

<template>
    <PageHeader :title="$t('Paramètres')" />
    <TabLinks
        :items="[
            { label: $t('Profil'), href: profile() },
            { label: $t('Sécurité'), href: security() },
            { label: $t('Affichage'), href: appearance() },
        ]"
    />
    <div class="max-w-xl space-y-12 pt-8"><slot /></div>
</template>
