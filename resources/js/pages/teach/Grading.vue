<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import GradingRow from '@/components/teach/GradingRow.vue';
import type { GradingItem } from '@/types';

defineProps<{ queue: GradingItem[] }>();
</script>

<template>
    <Head :title="$t('Corrections')" />
    <PageHeader
        :title="$t('Corrections')"
        :description="
            $t(
                'Les copies sont anonymes. Les questions fermées sont déjà notées : il ne reste que les réponses rédigées, le code et les fichiers.',
            )
        "
    />
    <EmptyState
        v-if="queue.length === 0"
        :title="$t('Aucune copie en attente')"
        :body="$t('Les copies arrivent ici dès que les candidats les remettent.')"
    />
    <ul v-else class="border-t border-rule-strong">
        <GradingRow v-for="item in queue" :key="item.id" :item="item" />
    </ul>
</template>
