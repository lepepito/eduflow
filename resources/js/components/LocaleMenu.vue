<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Languages } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLocale } from '@/lib/i18n';
import { update } from '@/routes/locale';

const { locale } = useLocale();
const languages = [
    { code: 'fr', name: 'Français' },
    { code: 'ar', name: 'العربية' },
    { code: 'en', name: 'English' },
];

const change = (code: unknown) =>
    // La page entière est rechargée dans la nouvelle langue, sens de lecture compris.
    router.put(
        update.url(),
        { locale: String(code) },
        { preserveState: false, onSuccess: () => window.location.reload() },
    );
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="icon" :aria-label="$t('Changer de langue')">
                <Languages class="size-5" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <DropdownMenuRadioGroup :model-value="locale" @update:model-value="change">
                <DropdownMenuRadioItem
                    v-for="language in languages"
                    :key="language.code"
                    :value="language.code"
                    :lang="language.code"
                >
                    {{ language.name }}
                </DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
