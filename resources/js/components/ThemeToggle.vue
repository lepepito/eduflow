<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/composables/useAppearance';

const { resolvedAppearance, updateAppearance } = useAppearance();
</script>

<template>
    <Button
        variant="ghost"
        size="icon"
        :aria-label="
            resolvedAppearance === 'dark' ? $t('Passer au cahier (clair)') : $t('Passer au tableau noir (sombre)')
        "
        @click="updateAppearance(resolvedAppearance === 'dark' ? 'light' : 'dark')"
    >
        <Sun v-if="resolvedAppearance === 'dark'" class="size-5" />
        <Moon v-else class="size-5" />
    </Button>
</template>
